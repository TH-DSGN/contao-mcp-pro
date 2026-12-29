<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Writer;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Monolog\ContaoContext;
use Contao\Database;
use Contao\DataContainer;
use Contao\DcaExtractor;
use Contao\StringUtil;
use Contao\System;
use Contao\Versions;
use Contao\Widget;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Attribute\AttributeBagInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use ThDsgn\ContaoMcpBundle\Security\BackendRequestScope;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\DcaSchema;
use ThDsgn\ContaoMcpBundle\Tool\Support\RecordPresenter;
use ThDsgn\ContaoMcpBundle\Tool\Support\Relations;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Usage\Usage;
use ThDsgn\ContaoMcpBundle\Usage\UsageFinder;

/**
 * The only place where tools write records. It behaves like the back end form
 * (DC_Table): DCA validation through the field widgets, field permissions, voter
 * checks, save, onbeforesubmit, onsubmit, oncreate and ondelete callbacks,
 * versions, tl_undo, tl_log and cache tags. A dry run executes everything inside
 * a transaction that is rolled back, and skips callbacks with side effects.
 */
class RecordWriter
{
    /**
     * Columns the writer sets itself; tools pass them as $core values.
     */
    public const CORE_FIELDS = ['id', 'pid', 'ptable', 'sorting', 'tstamp'];

    /**
     * DCA callbacks that send e-mails. MCP sends no e-mails, so they are skipped: comment
     * notifications to subscribers (on publishing) and to the author (on a reply).
     */
    private const MAIL_CALLBACKS = ['tl_comments::notifyOfReply', 'tl_comments::sendNotifications'];

    private int $depth = 0;

    /**
     * Request keys set for the previous record, see apply().
     *
     * @var list<string>
     */
    private array $postedKeys = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly ContaoFramework $framework,
        private readonly PermissionGuard $guard,
        private readonly DcaSchema $schema,
        private readonly FieldProcessor $fields,
        private readonly RecordPresenter $presenter,
        private readonly UrlGeneratorInterface $router,
        private readonly LoggerInterface $logger,
        private readonly RequestStack $requestStack,
        private readonly BackendRequestScope $backendScope,
        private readonly Relations $relations,
        private readonly object|null $virtualFieldsHandler = null,
        private readonly UsageFinder|null $usageFinder = null,
    ) {
    }

    /**
     * @param array<string, mixed>           $core     pid and ptable (set by the tool)
     * @param array<string, mixed>           $values   field values as JSON input
     * @param array<string, int>|string|null $position "first", "last" (default), {"before": id} or {"after": id}
     *
     * @throws ToolException
     */
    public function create(string $table, array $core, array $values, ToolContext $context, bool $dryRun = false, array|string|null $position = null): WriteResult
    {
        $this->prepare($table);

        $config = $GLOBALS['TL_DCA'][$table]['config'] ?? [];

        if (($config['closed'] ?? false) || ($config['notCreatable'] ?? false) || ($config['notEditable'] ?? false)) {
            throw new ToolException(ErrorCode::PermissionDenied, \sprintf('Records in "%s" cannot be created.', $table));
        }

        $set = [...$this->defaults($table), ...$core, 'tstamp' => 0];
        $voterSet = $set;

        foreach ($values as $field => $value) {
            // Let the voter see selector values like the content element type. They are not
            // stored before the validation: option callbacks accept the current value.
            if (\is_string($value) && \in_array($field, $GLOBALS['TL_DCA'][$table]['palettes']['__selector__'] ?? [], true)) {
                $voterSet[$field] = $value;
            }
        }

        if (!$this->guard->canCreate($table, $voterSet)) {
            throw new ToolException(ErrorCode::PermissionDenied, \sprintf('You may not create this record in "%s".', $table), 'Check the parent record and your permissions (e.g. allowed page or element types).');
        }

        return $this->transactional(
            $dryRun,
            function () use ($table, $set, $values, $context, $dryRun, $position): WriteResult {
                if ($this->hasSorting($table)) {
                    $set['sorting'] = $this->resolvePosition($table, (int) ($set['pid'] ?? 0), isset($set['ptable']) ? (string) $set['ptable'] : null, $position, null);
                }

                $this->connection->insert($table, $this->quoteKeys($this->combineVirtual($table, $set)), $this->types($table, $set));
                $id = (int) $this->connection->lastInsertId();
                $this->guard->forgetDecisions($table);
                $row = $this->fetch($table, $id);
                $dc = McpDataContainer::forTable($table, $id, $row);

                $this->rememberNewRecord($table, $id);

                if (!$dryRun) {
                    foreach ($GLOBALS['TL_DCA'][$table]['config']['oncreate_callback'] ?? [] as $callback) {
                        $this->call($callback, [$table, $id, $set, $dc]);
                    }

                    $this->log(\sprintf('A new entry "%s.id=%d" has been created', $table, $id), $context);
                }

                $changes = $this->apply($table, $this->fetch($table, $id), $values, $context, $dryRun, true);

                return new WriteResult($table, $id, 'create', $dryRun, $changes, record: $this->fetch($table, $id));
            },
        );
    }

    /**
     * @param array<string, mixed> $values field values as JSON input
     *
     * @throws ToolException
     */
    public function update(string $table, int $id, array $values, ToolContext $context, bool $dryRun = false): WriteResult
    {
        $this->prepare($table);

        if ($GLOBALS['TL_DCA'][$table]['config']['notEditable'] ?? false) {
            throw new ToolException(ErrorCode::PermissionDenied, \sprintf('Records in "%s" cannot be edited.', $table));
        }

        $row = $this->fetchOrFail($table, $id);

        if (!$this->guard->canUpdate($table, $row)) {
            throw new ToolException(ErrorCode::PermissionDenied, \sprintf('You may not edit record %d of "%s".', $id, $table));
        }

        return $this->transactional(
            $dryRun,
            function () use ($table, $id, $row, $values, $context, $dryRun): WriteResult {
                $changes = $this->apply($table, $row, $values, $context, $dryRun, false);

                return new WriteResult($table, $id, 'update', $dryRun, $changes, record: $this->fetch($table, $id));
            },
        );
    }

    /**
     * Restores a stored version (tl_version) of a record like the version menu of the
     * back end: Contao\Versions::restore() writes the values and runs the
     * onrestore_version callbacks, the caches of the record are invalidated.
     *
     * @throws ToolException
     */
    public function restoreVersion(string $table, int $id, int $version, ToolContext $context, bool $dryRun = false): WriteResult
    {
        $this->prepare($table);

        $config = $GLOBALS['TL_DCA'][$table]['config'] ?? [];

        if (!($config['enableVersioning'] ?? false) || ($config['hideVersionMenu'] ?? false)) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Records of "%s" have no versions that can be restored.', $table));
        }

        if ($config['notEditable'] ?? false) {
            throw new ToolException(ErrorCode::PermissionDenied, \sprintf('Records in "%s" cannot be edited.', $table));
        }

        $row = $this->fetchOrFail($table, $id);

        $data = $this->connection->fetchOne('SELECT data FROM tl_version WHERE fromTable = ? AND pid = ? AND version = ?', [$table, $id, $version]);
        $data = false === $data ? null : StringUtil::deserialize($data);

        if (!\is_array($data)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Version %d of record %d of "%s" does not exist.', $version, $id, $table), 'Call version_list to see the versions.');
        }

        // Compare and check virtual fields one by one, a missing value is an empty field
        $virtual = array_fill_keys(array_keys($this->virtualFields($table)), null);
        $row = [...$virtual, ...$row];
        $data = [...$virtual, ...$this->presenter->expandVirtualFields($table, $data)];

        // The values Versions::restore() writes (it skips these fields as well)
        $restored = array_diff_key(array_intersect_key($data, $row), array_flip(['id', 'pid', 'ptable', 'sorting', 'tstamp']));
        $restored = array_filter($restored, static fn (string $field): bool => false !== ($GLOBALS['TL_DCA'][$table]['fields'][$field]['eval']['versionize'] ?? null), ARRAY_FILTER_USE_KEY);
        $restored = array_filter($restored, fn (mixed $value, string $field): bool => $this->differs($row[$field] ?? null, $value), ARRAY_FILTER_USE_BOTH);

        if (!$this->guard->canUpdate($table, $row, $restored)) {
            throw new ToolException(ErrorCode::PermissionDenied, \sprintf('You may not restore this version of record %d of "%s".', $id, $table), 'Check your permissions, e.g. allowed page or element types.');
        }

        $denied = array_values(array_filter(array_keys($restored), fn (string $field): bool => !$this->guard->canEditField($table, $field)));

        if ([] !== $denied) {
            throw new ToolException(ErrorCode::PermissionDenied, \sprintf('Restoring this version would change fields you may not edit: %s.', implode(', ', $denied)), 'Ask an administrator to restore it.');
        }

        $changes = [];

        foreach ($restored as $field => $value) {
            if (!$this->schema->isHidden($table, $field)) {
                $changes[$field] = ['old' => $this->presenter->value($table, $field, $row[$field] ?? null), 'new' => $this->presenter->value($table, $field, $value)];
            }
        }

        return $this->transactional(
            $dryRun,
            function () use ($table, $id, $row, $version, $changes, $context, $dryRun): WriteResult {
                if (!$dryRun) {
                    $versions = $this->versions($table, $id, $row, $context);
                    $versions->initialize();

                    try {
                        $versions->restore($version);
                    } catch (\Throwable $e) {
                        throw new ToolException(ErrorCode::InternalError, \sprintf('Version %d could not be restored.', $version), 'See the Contao system log.', previous: $e);
                    }

                    $this->invalidate(McpDataContainer::forTable($table, $id, $row), $row);
                }

                return new WriteResult($table, $id, 'restore_version', $dryRun, $changes, record: $this->fetch($table, $id));
            },
        );
    }

    /**
     * Changes the position of a record (new parent and/or position among the
     * siblings), like the "cut" action of the back end.
     *
     * @param array<string, mixed>           $core     new pid and ptable (omit to keep the parent)
     * @param array<string, int>|string|null $position "first", "last" (default), {"before": id} or {"after": id}
     *
     * @throws ToolException
     */
    public function move(string $table, int $id, array $core, ToolContext $context, bool $dryRun = false, array|string|null $position = null): WriteResult
    {
        $this->prepare($table);

        if ($GLOBALS['TL_DCA'][$table]['config']['notSortable'] ?? false) {
            throw new ToolException(ErrorCode::PermissionDenied, \sprintf('Records in "%s" cannot be moved.', $table));
        }

        $row = $this->fetchOrFail($table, $id);
        $pid = (int) ($core['pid'] ?? $row['pid']);
        $ptable = \array_key_exists('ptable', $row) ? (string) ($core['ptable'] ?? $row['ptable']) : null;

        $this->denyCycle($table, $id, $pid, $ptable);

        $target = ['pid' => $pid, 'sorting' => (int) ($row['sorting'] ?? 0)];

        if (null !== $ptable) {
            $target['ptable'] = $ptable;
        }

        if (!$this->guard->canUpdate($table, $row, $target)) {
            throw new ToolException(ErrorCode::PermissionDenied, \sprintf('You may not move record %d of "%s" to this position.', $id, $table), 'Check that you may edit both the record and the new parent.');
        }

        return $this->transactional(
            $dryRun,
            function () use ($table, $id, $row, $target, $position, $context, $dryRun): WriteResult {
                if ($this->hasSorting($table)) {
                    $target['sorting'] = $this->resolvePosition($table, $target['pid'], $target['ptable'] ?? null, $position, $id);
                }

                $this->connection->update($table, $this->quoteKeys([...$target, 'tstamp' => time()]), ['id' => $id]);

                $changes = [];

                foreach ($target as $field => $value) {
                    if ((string) ($row[$field] ?? '') !== (string) $value) {
                        $changes[$field] = ['old' => $this->presenter->value($table, $field, $row[$field] ?? null), 'new' => $this->presenter->value($table, $field, $value)];
                    }
                }

                if (!$dryRun && [] !== $changes) {
                    // Old and new parent
                    $this->invalidate(McpDataContainer::forTable($table, $id, $row), $row);
                    $this->invalidate(McpDataContainer::forTable($table, $id, $this->fetch($table, $id)), $this->fetch($table, $id));
                    $this->log(\sprintf('Record "%s.id=%d" has been moved', $table, $id), $context);
                }

                return new WriteResult($table, $id, 'move', $dryRun, $changes, record: $this->fetch($table, $id));
            },
        );
    }

    /**
     * Sorting value for a record at the requested position among its siblings.
     * Siblings are renumbered in steps of 128 like in the back end.
     *
     * @param array<string, int>|string|null $position
     *
     * @throws ToolException
     */
    private function resolvePosition(string $table, int $pid, string|null $ptable, array|string|null $position, int|null $exclude): int
    {
        $quoted = $this->connection->quoteIdentifier($table);
        $sql = "SELECT id FROM $quoted WHERE pid = ?";
        $params = [$pid];

        if (null !== $ptable && ($GLOBALS['TL_DCA'][$table]['config']['dynamicPtable'] ?? false)) {
            $sql .= ' AND ptable = ?';
            $params[] = $ptable;
        }

        if (null !== $exclude) {
            $sql .= ' AND id != ?';
            $params[] = $exclude;
        }

        $siblings = array_map('intval', $this->connection->fetchFirstColumn($sql.' ORDER BY sorting, id', $params));

        $index = match (true) {
            null === $position, 'last' === $position => \count($siblings),
            'first' === $position => 0,
            \is_array($position) && isset($position['before']) => $this->siblingIndex($siblings, (int) $position['before']),
            \is_array($position) && isset($position['after']) => $this->siblingIndex($siblings, (int) $position['after']) + 1,
            default => throw new ToolException(ErrorCode::ValidationFailed, 'Invalid position.', 'Use "first", "last", {"before": id} or {"after": id}.'),
        };

        array_splice($siblings, $index, 0, [0]);

        $sorting = 128;

        foreach ($siblings as $i => $siblingId) {
            $value = ($i + 1) * 128;

            if (0 === $siblingId) {
                $sorting = $value;
            } else {
                $this->connection->executeStatement("UPDATE $quoted SET sorting = ? WHERE id = ? AND sorting != ?", [$value, $siblingId, $value]);
            }
        }

        return $sorting;
    }

    /**
     * @param list<int> $siblings
     *
     * @throws ToolException
     */
    private function siblingIndex(array $siblings, int $id): int
    {
        $index = array_search($id, $siblings, true);

        if (false === $index) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Record %d is not a sibling at the target position.', $id), '"before" and "after" must name a record with the same parent.');
        }

        return $index;
    }

    /**
     * A record must not become a child of itself or of one of its descendants.
     *
     * @throws ToolException
     */
    private function denyCycle(string $table, int $id, int $pid, string|null $ptable): void
    {
        $nested = DataContainer::MODE_TREE === ($GLOBALS['TL_DCA'][$table]['list']['sorting']['mode'] ?? null) || $ptable === $table;

        if (!$nested) {
            return;
        }

        $quoted = $this->connection->quoteIdentifier($table);

        for ($current = $pid, $i = 0; $current > 0 && $i < 100; ++$i) {
            if ($current === $id) {
                throw new ToolException(ErrorCode::ValidationFailed, 'A record cannot be moved into itself or one of its children.');
            }

            $parent = $this->connection->fetchAssociative("SELECT * FROM $quoted WHERE id = ?", [$current]);

            if (false === $parent || (\array_key_exists('ptable', $parent) && $parent['ptable'] !== $table)) {
                break;
            }

            $current = (int) $parent['pid'];
        }
    }

    private function hasSorting(string $table): bool
    {
        return isset($GLOBALS['TL_DCA'][$table]['fields']['sorting']);
    }

    /**
     * Deletes a record with all child records and stores everything in tl_undo.
     *
     * @throws ToolException
     */
    public function delete(string $table, int $id, ToolContext $context, bool $dryRun = false, bool $ignoreReferences = false): WriteResult
    {
        $this->prepare($table);

        if ($GLOBALS['TL_DCA'][$table]['config']['notDeletable'] ?? false) {
            throw new ToolException(ErrorCode::PermissionDenied, \sprintf('Records in "%s" cannot be deleted.', $table));
        }

        $row = $this->fetchOrFail($table, $id);

        if (!$this->guard->canDelete($table, $row)) {
            throw new ToolException(ErrorCode::PermissionDenied, \sprintf('You may not delete record %d of "%s".', $id, $table));
        }

        $delete = $this->collectDelete($table, $id);
        $usages = $this->usageFinder?->findRecords($this->deletionScope($table, $id)) ?? [];

        if ([] !== $usages && !$ignoreReferences) {
            throw self::blockedByUsage(\sprintf('Record %d of "%s"', $id, $table), $usages);
        }

        $data = [];
        $affected = 0;

        foreach ($delete as $deleteTable => $ids) {
            foreach ($ids as $k => $deleteId) {
                $record = $this->connection->fetchAssociative('SELECT * FROM '.$this->connection->quoteIdentifier($deleteTable).' WHERE id = ?', [$deleteId]);

                if (false !== $record) {
                    $data[$deleteTable][$k] = $record;
                }

                ++$affected;
            }
        }

        if ($dryRun) {
            return new WriteResult($table, $id, 'delete', true, deleted: $delete);
        }

        return $this->transactional(
            false,
            function () use ($table, $id, $row, $delete, $data, $affected, $context, $usages): WriteResult {
                $this->connection->insert(
                    'tl_undo',
                    $this->quoteKeys([
                        'pid' => (int) $context->user->id,
                        'tstamp' => time(),
                        'fromTable' => $table,
                        'query' => 'DELETE FROM '.$table.' WHERE id='.$id,
                        'affectedRows' => $affected,
                        'data' => serialize($data),
                    ]),
                );

                // Contao passes the insert ID as string
                $undoId = (string) $this->connection->lastInsertId();
                $dc = McpDataContainer::forTable($table, $id, $row);

                foreach ($GLOBALS['TL_DCA'][$table]['config']['ondelete_callback'] ?? [] as $callback) {
                    $this->call($callback, [$dc, $undoId]);
                }

                $this->invalidate($dc, $row);

                foreach (array_reverse($delete) as $deleteTable => $ids) {
                    foreach ($ids as $deleteId) {
                        $this->connection->delete($deleteTable, ['id' => $deleteId]);
                    }
                }

                $this->log('DELETE FROM '.$table.' WHERE id='.$id, $context);

                if ([] !== $usages) {
                    $this->log(\sprintf('Record %d of "%s" was deleted with ignore_references although %d references point to it', $id, $table, \count($usages)), $context);
                }

                return new WriteResult($table, $id, 'delete', false, deleted: $delete, undoId: (int) $undoId);
            },
        );
    }

    /**
     * Like DC_Table::create(): listeners use the list of new records, e.g. to add the
     * first article to a new page.
     */
    private function rememberNewRecord(string $table, int $id): void
    {
        $session = $this->requestStack->getCurrentRequest()?->getSession();

        try {
            $bag = $session?->getBag('contao_backend');
        } catch (\InvalidArgumentException) {
            return;
        }

        if (!$bag instanceof AttributeBagInterface) {
            return;
        }

        $newRecords = $bag->get('new_records');
        $newRecords = \is_array($newRecords) ? $newRecords : [];
        $newRecords[$table][] = $id;

        $bag->set('new_records', $newRecords);
    }

    /**
     * Validates and saves the field values of an existing (or just created) record.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $values
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function apply(string $table, array $row, array $values, ToolContext $context, bool $dryRun, bool $isNew): array
    {
        $id = (int) $row['id'];
        $dc = McpDataContainer::forTable($table, $id, $row);
        $tentative = $this->tentativeRow($table, $row, $values);
        $palette = $this->schema->paletteFields($table, $tentative, $dc);

        $this->checkFields($table, $values, $palette);

        $errors = [];
        $processed = [];

        $request = $this->requestStack->getCurrentRequest();
        $form = $request?->request;

        // One MCP call may write several records: callbacks must not see the values of
        // the previous one
        foreach ($this->postedKeys as $key) {
            $form?->remove($key);
        }

        $this->postedKeys = [];

        $this->post($request, 'FORM_SUBMIT', $table);

        foreach ($values as $field => $input) {
            try {
                [$processed[$field], $post] = $this->fields->process($table, $field, $this->schema->recordField($table, $field, $tentative) ?? [], $input, $row[$field] ?? null, $dc);

                $this->post($request, $field, $post);
            } catch (FieldError $e) {
                $errors[$field] = $e->getMessage();
            }
        }

        // New records: palette fields that were not passed still run through their save
        // callbacks (e.g. the alias is generated) and must not be mandatory
        $implicit = [];

        if ($isNew) {
            foreach ($palette as $field) {
                if (\array_key_exists($field, $values) || \in_array($field, self::CORE_FIELDS, true)) {
                    continue;
                }

                $config = $this->schema->recordField($table, $field, $tentative);

                if (null === $config || !isset($config['inputType']) || $this->schema->isHidden($table, $field)) {
                    continue;
                }

                $current = $row[$field] ?? null;

                if (($config['eval']['mandatory'] ?? false) && $this->isEmpty($current) && empty($config['save_callback']) && $this->isMandatory($table, $field, $config, $current, $dc)) {
                    $errors[$field] = 'This field is mandatory.';
                    continue;
                }

                if ($this->guard->canEditField($table, $field)) {
                    // The back end form submits strings
                    $implicit[$field] = match (true) {
                        null === $current => '',
                        \is_bool($current) => $current ? '1' : '',
                        \is_scalar($current) => (string) $current,
                        default => $current,
                    };

                    if (!$form?->has($field) && \is_string($implicit[$field])) {
                        // The browser posts what the form shows: plain text decoded
                        $this->post($request, $field, DcaSchema::allowsHtml($config) ? $implicit[$field] : InputEncoder::decode($implicit[$field]));
                    }
                }
            }
        }

        if ([] !== $errors) {
            throw $this->validationFailed($errors);
        }

        $related = [];

        foreach (array_keys($processed) as $field) {
            if (null === $this->relations->relation($table, $field)) {
                continue;
            }

            $csv = $this->schema->field($table, $field)['eval']['csv'] ?? null;
            $csv = \is_string($csv) && '' !== $csv ? $csv : null;

            $new = $processed[$field];
            $new = \is_string($new) && null !== $csv ? explode($csv, $new) : StringUtil::deserialize($new, true);
            $new = array_values(array_unique(array_filter(array_map('strval', $new), static fn (string $v): bool => '' !== $v)));

            $old = $this->relations->values($table, $field, $row);

            if (!$this->relations->isOrdered($table, $field)) {
                sort($new);
                sort($old);
            }

            // Unchanged relations need no permission and are not written again
            if ($new === $old) {
                unset($processed[$field]);
            } else {
                $related[$field] = $this->relations->present($table, $field, $row);

                // Without duplicates, the relation table does not allow them
                $processed[$field] = null !== $csv ? implode($csv, $new) : serialize($new);
            }
        }

        foreach ($processed as $field => $value) {
            if ((isset($related[$field]) || $this->differs($row[$field] ?? null, $value)) && !$this->guard->canEditField($table, $field)) {
                throw new ToolException(ErrorCode::FieldNotAllowed, \sprintf('You may not edit the field "%s".', $field), 'Ask an administrator for the field permission ("allowed excluded fields") in your user group.');
            }
        }

        $submit = [];

        foreach ([...$processed, ...$implicit] as $field => $value) {
            $config = $this->schema->recordField($table, $field, $tentative) ?? [];
            $dc->setField($field, $row[$field] ?? null);

            if (isset($related[$field])) {
                $this->relations->clear($table, $field, $row);
            }

            try {
                foreach ($config['save_callback'] ?? [] as $callback) {
                    $value = $this->call($callback, [$value, $dc]);
                }

                if (($config['eval']['unique'] ?? false) && (\is_array($value) || '' !== (string) $value) && !Database::getInstance()->isUniqueValue($table, $field, $value, $id)) {
                    throw new FieldError(\sprintf('The value of "%s" must be unique, another record already uses it.', $field));
                }
            } catch (\Exception|FieldError $e) {
                $errors[$field] = $e->getMessage();

                continue;
            }

            if (!\is_array($value) && '' === (string) $value && ($config['eval']['doNotSaveEmpty'] ?? false)) {
                continue;
            }

            if (!\is_array($value) && '' === (string) $value) {
                $value = Widget::getEmptyValueByFieldType($config['sql'] ?? []);
            }

            if ($this->differs($row[$field] ?? null, $value) || ($config['eval']['alwaysSave'] ?? false) || ($isNew && \array_key_exists($field, $processed))) {
                $submit[$field] = \is_array($value) ? serialize($value) : $value;
                $dc->setRecordValue($field, StringUtil::deserialize($value));
            }
        }

        if ([] !== $errors) {
            throw $this->validationFailed($errors);
        }

        if ([] === $submit && [] === $related && !$isNew) {
            return [];
        }

        foreach ($GLOBALS['TL_DCA'][$table]['config']['onbeforesubmit_callback'] ?? [] as $callback) {
            try {
                $submit = $this->call($callback, [$submit, $dc]);
            } catch (\Exception $e) {
                throw $this->validationFailed(['_record' => $e->getMessage()]);
            }

            if (!\is_array($submit)) {
                throw new \RuntimeException('The onbeforesubmit_callback must return the values.');
            }
        }

        // A new record was inserted with the DCA defaults (e.g. the first module type);
        // the voter checked the passed selector values on create already
        $current = $row;

        if ($isNew) {
            $selectors = $GLOBALS['TL_DCA'][$table]['palettes']['__selector__'] ?? [];
            $current = [...$row, ...array_intersect_key($submit, array_flip(\is_array($selectors) ? $selectors : []))];
        }

        if (!$this->guard->canUpdate($table, $current, $submit)) {
            throw new ToolException(ErrorCode::PermissionDenied, \sprintf('You may not save these values in record %d of "%s".', $id, $table), 'Check your permissions, e.g. allowed page or element types.');
        }

        // Store the previous state as the first version if there is none yet
        if (!$isNew && !$dryRun) {
            $this->versions($table, $id, $row, $context)->initialize();
        }

        $submit['tstamp'] = time();

        $this->emptyFallbackFields($table, $row, $submit);

        $this->connection->update($table, $this->quoteKeys($this->combineVirtual($table, $submit, $row)), ['id' => $id], $this->types($table, $submit));

        // Callbacks of later records in the same call (also in a dry run) must see the
        // new values, e.g. the type of a new accordion for the palette of its elements
        DataContainer::clearCurrentRecordCache($id, $table);

        $after = $this->fetch($table, $id);
        $changes = [];

        foreach ($submit as $field => $value) {
            if ('tstamp' === $field || (!$isNew && !$this->differs($row[$field] ?? null, $after[$field] ?? null))) {
                continue;
            }

            if ($isNew && !\array_key_exists($field, $processed) && $this->isEmpty($after[$field] ?? null)) {
                continue;
            }

            $changes[$field] = [
                'old' => $isNew ? null : $this->presenter->value($table, $field, $row[$field] ?? null),
                'new' => $this->presenter->value($table, $field, $after[$field] ?? null),
            ];
        }

        foreach ($related as $field => $old) {
            $changes[$field] = ['old' => $isNew ? null : $old, 'new' => $this->relations->present($table, $field, $after)];
        }

        if ($dryRun) {
            return $changes;
        }

        $dc->setRecordValue('tstamp', $submit['tstamp']);

        foreach ($GLOBALS['TL_DCA'][$table]['config']['onsubmit_callback'] ?? [] as $callback) {
            $this->call($callback, [$dc]);
        }

        $this->versions($table, $id, $after, $context)->create();
        $this->invalidate($dc, $after);

        return $changes;
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string>         $palette
     *
     * @throws ToolException
     */
    private function checkFields(string $table, array $values, array $palette): void
    {
        foreach (array_keys($values) as $field) {
            if (\in_array($field, self::CORE_FIELDS, true)) {
                throw new ToolException(ErrorCode::FieldNotAllowed, \sprintf('The field "%s" is set by the tool, not as a value.', $field), 'Use the parent and position parameters or the *_move tool.');
            }

            if (null === $this->schema->field($table, $field)) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The field "%s" does not exist in "%s".', $field, $table), 'Read the record with the matching *_get tool to see the available fields.');
            }

            if ($this->schema->isHidden($table, $field)) {
                throw new ToolException(ErrorCode::FieldNotAllowed, \sprintf('The field "%s" cannot be set through MCP.', $field));
            }

            if (!\in_array($field, $palette, true)) {
                // An unknown type has no palette; report the type, not the first field
                $type = $values['type'] ?? null;

                if (\is_string($type) && '' !== $type && \in_array('type', $GLOBALS['TL_DCA'][$table]['palettes']['__selector__'] ?? [], true) && !isset($GLOBALS['TL_DCA'][$table]['palettes'][$type])) {
                    throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Unknown type "%s".', $type), 'Read existing records with the matching *_get tool or the tool description for the available types.');
                }

                throw new ToolException(ErrorCode::FieldNotAllowed, \sprintf('The field "%s" is not available for this record (type or selected options).', $field), 'Available fields: '.implode(', ', array_diff($palette, self::CORE_FIELDS)).'.');
            }
        }
    }

    /**
     * The row with the new selector values, to resolve the palette.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function tentativeRow(string $table, array $row, array $values): array
    {
        foreach ($values as $field => $value) {
            $row[$field] = match (true) {
                \is_bool($value) => $value ? '1' : '',
                \is_scalar($value), null === $value => (string) $value,
                default => $row[$field] ?? null,
            };
        }

        return $row;
    }

    /**
     * Whether a mandatory field stays mandatory after its attributes callbacks (e.g.
     * the page template of classic layouts in Contao 5.7+).
     *
     * @param array<string, mixed> $config
     */
    private function isMandatory(string $table, string $field, array $config, mixed $current, DataContainer&WriterDataContainerInterface $dc): bool
    {
        if (empty($config['attributes_callback'])) {
            return true;
        }

        $dc->setField($field, $current);

        try {
            return (bool) (Widget::getAttributesFromDca($config, $field, StringUtil::deserialize($current), $field, $table, $dc)['mandatory'] ?? false);
        } catch (\Throwable) {
            // Option callbacks may need a back end request; keep the DCA setting then
            return true;
        }
    }

    /**
     * @param array<string, string> $errors
     */
    private function validationFailed(array $errors): ToolException
    {
        $message = implode(' ', array_map(static fn (string $field, string $error): string => '_record' === $field ? $error : $field.': '.$error, array_keys($errors), $errors));

        return new ToolException(ErrorCode::ValidationFailed, $message, 'Fix the listed fields and try again.', ['fields' => $errors]);
    }

    /**
     * @return array<string, mixed>
     */
    private function defaults(string $table): array
    {
        $columns = array_map('strtolower', array_keys($this->connection->createSchemaManager()->listTableColumns($table)));
        $virtual = $this->virtualFields($table);
        $set = [];

        foreach ($this->schema->fields($table) as $field => $config) {
            if (!\array_key_exists('default', $config) || (!\in_array(strtolower($field), $columns, true) && !isset($virtual[$field]))) {
                continue;
            }

            $default = $config['default'];

            if ($default instanceof \Closure) {
                $default = $default(McpDataContainer::forTable($table, 0));
            }

            $set[$field] = \is_array($default) ? serialize($default) : $default;
        }

        return $set;
    }

    /**
     * Same as DC_Table::deleteChildren(): the record, its subtree and all child records.
     *
     * @return array<string, list<int>>
     */
    private function collectDelete(string $table, int $id): array
    {
        $delete = [];
        $mode = $GLOBALS['TL_DCA'][$table]['list']['sorting']['mode'] ?? null;
        $ptable = $GLOBALS['TL_DCA'][$table]['config']['ptable'] ?? null;

        if (!$ptable && DataContainer::MODE_TREE === $mode) {
            $delete[$table] = [$id, ...array_values(array_map('intval', Database::getInstance()->getChildRecords($id, $table)))];
        } else {
            $delete[$table] = [$id];
        }

        foreach ($delete[$table] as $recordId) {
            $this->collectChildren($table, $recordId, $delete);
        }

        return $delete;
    }

    /**
     * @param array<string, list<int>> $delete
     *
     * @param-out array<string, list<int>> $delete
     */
    private function collectChildren(string $table, int $id, array &$delete): void
    {
        $ctable = $GLOBALS['TL_DCA'][$table]['config']['ctable'] ?? [];

        if (!\is_array($ctable)) {
            return;
        }

        foreach ($ctable as $childTable) {
            if (!\is_string($childTable)) {
                continue;
            }

            $this->guard->loadDca($childTable);

            if ($GLOBALS['TL_DCA'][$childTable]['config']['doNotDeleteRecords'] ?? false) {
                continue;
            }

            $quoted = $this->connection->quoteIdentifier($childTable);

            $ids = $GLOBALS['TL_DCA'][$childTable]['config']['dynamicPtable'] ?? false
                ? $this->connection->fetchFirstColumn("SELECT id FROM $quoted WHERE pid = ? AND ptable = ?", [$id, $table])
                : $this->connection->fetchFirstColumn("SELECT id FROM $quoted WHERE pid = ?", [$id]);

            foreach ($ids as $childId) {
                $delete[$childTable] = [...$delete[$childTable] ?? [], (int) $childId];

                $this->collectChildren($childTable, (int) $childId, $delete);
            }
        }
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $submit
     */
    private function emptyFallbackFields(string $table, array $row, array $submit): void
    {
        foreach ($submit as $field => $value) {
            $config = $this->schema->field($table, $field) ?? [];

            if (!$value || !($config['eval']['fallback'] ?? false)) {
                continue;
            }

            $empty = Widget::getEmptyValueByFieldType($config['sql'] ?? []);

            $column = $this->connection->quoteIdentifier($field);
            $quotedTable = $this->connection->quoteIdentifier($table);

            if (DataContainer::MODE_PARENT === ($GLOBALS['TL_DCA'][$table]['list']['sorting']['mode'] ?? null)) {
                $this->connection->executeStatement("UPDATE $quotedTable SET $column = ? WHERE pid = ?", [$empty, $row['pid'] ?? 0]);
            } else {
                $this->connection->executeStatement("UPDATE $quotedTable SET $column = ?", [$empty]);
            }
        }
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function combineVirtual(string $table, array $values, array $row = []): array
    {
        if (null === $this->virtualFieldsHandler || !method_exists($this->virtualFieldsHandler, 'combineFields')) {
            return $values;
        }

        $virtual = $this->virtualFields($table);

        if ([] === $virtual) {
            return $values;
        }

        if ([] !== $row) {
            $expanded = method_exists($this->virtualFieldsHandler, 'expandFields') ? $this->virtualFieldsHandler->expandFields($row, $table) : $row;
            $values = [...array_intersect_key($expanded, $virtual), ...$values];
        }

        return $this->virtualFieldsHandler->combineFields($values, $table);
    }

    /**
     * @return array<string, string>
     */
    private function virtualFields(string $table): array
    {
        return $this->extractorCall($table, 'getVirtualFields');
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, string>
     */
    private function types(string $table, array $values): array
    {
        $targets = $this->extractorCall($table, 'getVirtualTargets');
        $types = [];

        foreach (array_keys($values) as $field) {
            $type = $GLOBALS['TL_DCA'][$table]['fields'][$field]['sql']['type'] ?? null;

            if (\is_string($type) && Type::hasType($type)) {
                $types[$this->connection->quoteIdentifier($field)] = $type;
            }
        }

        foreach ($targets as $target) {
            if (\is_string($target)) {
                $types[$this->connection->quoteIdentifier($target)] = Types::JSON;
            }
        }

        return $types;
    }

    /**
     * Virtual fields exist since Contao 5.6.
     *
     * @return array<mixed>
     */
    private function extractorCall(string $table, string $method): array
    {
        $extractor = DcaExtractor::getInstance($table);
        $callable = [$extractor, $method];

        return \is_callable($callable) ? (array) $callable() : [];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function versions(string $table, int $id, array $row, ToolContext $context): Versions
    {
        $versions = new Versions($table, $id);
        $versions->setUsername((string) $context->user->username);
        $versions->setUserId((int) $context->user->id);
        $versions->setEditUrl($this->editUrl($table, $row));

        return $versions;
    }

    /**
     * The back end edit URL as Contao stores it in tl_version (without leading slash
     * and request token).
     *
     * @param array<string, mixed> $row
     */
    private function editUrl(string $table, array $row): string
    {
        $ptable = $GLOBALS['TL_DCA'][$table]['config']['dynamicPtable'] ?? false ? (string) ($row['ptable'] ?? '') : (string) ($GLOBALS['TL_DCA'][$table]['config']['ptable'] ?? '');
        $module = $this->backendModule($table) ?? ('' !== $ptable ? $this->backendModule($ptable) : null);
        $params = ['do' => $module ?? '', 'act' => 'edit', 'id' => (int) $row['id']];

        if (null !== $module && null === $this->backendModule($table, true)) {
            $params['table'] = $table;
        }

        return ltrim($this->router->generate('contao_backend', $params), '/');
    }

    /**
     * The back end module that manages the table (as first table when $primary).
     */
    private function backendModule(string $table, bool $primary = false): string|null
    {
        foreach ($GLOBALS['BE_MOD'] ?? [] as $group) {
            foreach ((array) $group as $name => $module) {
                $tables = \is_array($module['tables'] ?? null) ? $module['tables'] : [];

                if ($primary ? ($tables[0] ?? null) === $table : \in_array($table, $tables, true)) {
                    return (string) $name;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function invalidate(DataContainer&WriterDataContainerInterface $dc, array $row): void
    {
        $table = $dc->table;

        // Tables without a list mode (e.g. tl_files with DC_Folder) have no parent tags;
        // DataContainer::invalidateCacheTags() would read the missing mode
        if (!isset($GLOBALS['TL_DCA'][$table]['list']['sorting']['mode'])) {
            // Contao 5.3 uses the FOSHttpCache manager, newer versions their own
            $container = System::getContainer();
            $tagManager = $container->get($container->has('contao.cache.tag_manager') ? 'contao.cache.tag_manager' : 'fos_http_cache.cache_manager');

            if (method_exists($tagManager, 'invalidateTags')) {
                $tagManager->invalidateTags(['contao.db.'.$table, 'contao.db.'.$table.'.'.$dc->recordId()]);
            }

            return;
        }

        $dc->setRecordValue('pid', $row['pid'] ?? null);
        $dc->invalidateCacheTags();
    }

    /**
     * The records a delete would remove: the record, its subrecords in tree tables
     * and its child records.
     *
     * @return array<string, list<int>>
     */
    public function deletionScope(string $table, int $id): array
    {
        $this->prepare($table);

        return $this->collectDelete($table, $id);
    }

    /**
     * @param list<Usage> $usages
     */
    public static function blockedByUsage(string $subject, array $usages): ToolException
    {
        return new ToolException(
            ErrorCode::BlockedByUsage,
            \sprintf('%s is still used by %s. These would break.', $subject, UsageFinder::describe($usages)),
            'Do NOT change or delete anything on your own: name these usages to the user and ask how to proceed. Only after the user agreed, remove the references (e.g. with the update tools) and try again, or repeat with ignore_references: true to go ahead anyway.',
            ['usages' => array_map(static fn (Usage $usage): array => $usage->toArray(), \array_slice($usages, 0, 50)), 'usage_count' => \count($usages)],
        );
    }

    private function log(string $message, ToolContext $context): void
    {
        $this->logger->info($message.' (via MCP)', ['contao' => new ContaoContext(__METHOD__, ContaoContext::GENERAL, (string) $context->user->username, null, null, 'BE')]);
    }

    private function post(Request|null $request, string $key, mixed $value): void
    {
        if (null === $request) {
            return;
        }

        $request->request->set($key, $value);
        $this->postedKeys[] = $key;
    }

    /**
     * @param list<mixed> $arguments
     */
    private function call(mixed $callback, array $arguments): mixed
    {
        if (\is_array($callback) && isset($callback[0], $callback[1]) && \is_string($callback[0]) && \is_string($callback[1]) && \in_array($callback[0].'::'.$callback[1], self::MAIL_CALLBACKS, true)) {
            return $arguments[0] ?? null;
        }

        if (\is_array($callback) && isset($callback[0], $callback[1]) && \is_string($callback[1])) {
            return System::importStatic($callback[0])->{$callback[1]}(...$arguments);
        }

        if (\is_callable($callback)) {
            return $callback(...$arguments);
        }

        return $arguments[0] ?? null;
    }

    /**
     * @template T
     *
     * @param \Closure(): T $operation
     *
     * @return T
     */
    private function transactional(bool $dryRun, \Closure $operation): mixed
    {
        // DCA callbacks expect the back end form request: a POST request with the
        // submitted values (Input::post()) and a session
        $this->backendScope->push();

        // Inside a batch, the outer transaction decides about commit or rollback
        if ($this->depth > 0) {
            try {
                return $operation();
            } finally {
                $this->backendScope->pop();
            }
        }

        $this->connection->beginTransaction();
        ++$this->depth;

        try {
            $result = $operation();
        } catch (\Throwable $e) {
            $this->connection->rollBack();

            throw $e;
        } finally {
            --$this->depth;
            $this->backendScope->pop();
        }

        $dryRun ? $this->connection->rollBack() : $this->connection->commit();

        return $result;
    }

    /**
     * Runs several writes in one transaction: all or nothing. In a dry run everything
     * is rolled back at the end; pass the same dry run flag to the single writes so
     * they skip callbacks with side effects.
     *
     * @template T
     *
     * @param \Closure(): T $operation
     *
     * @return T
     */
    public function batch(bool $dryRun, \Closure $operation): mixed
    {
        if ($this->depth > 0) {
            return $operation();
        }

        $this->connection->beginTransaction();
        ++$this->depth;

        try {
            $result = $operation();
        } catch (\Throwable $e) {
            $this->connection->rollBack();

            throw $e;
        } finally {
            --$this->depth;
        }

        $dryRun ? $this->connection->rollBack() : $this->connection->commit();

        return $result;
    }

    private function prepare(string $table): void
    {
        $this->guard->loadDca($table);

        $this->framework->getAdapter(System::class)->loadLanguageFile('default');
        $this->framework->getAdapter(System::class)->loadLanguageFile($table);
    }

    /**
     * @return array<string, mixed>
     */
    private function fetch(string $table, int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.$this->connection->quoteIdentifier($table).' WHERE id = ?', [$id]);

        // Like DataContainer::getCurrentRecord(): virtual fields as separate values
        return false === $row ? [] : $this->presenter->expandVirtualFields($table, $row);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ToolException
     */
    private function fetchOrFail(string $table, int $id): array
    {
        $row = $this->fetch($table, $id);

        if ([] === $row || !$this->guard->canRead($table, $row)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Record %d of "%s" does not exist or is not visible to you.', $id, $table));
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function quoteKeys(array $values): array
    {
        $quoted = [];

        foreach ($values as $key => $value) {
            $quoted[$this->connection->quoteIdentifier($key)] = $value;
        }

        return $quoted;
    }

    private function differs(mixed $old, mixed $new): bool
    {
        // Virtual fields may hold arrays
        $old = \is_array($old) ? serialize($old) : $old;
        $new = \is_array($new) ? serialize($new) : $new;

        return (string) $old !== (string) $new || (null === $old) !== (null === $new) && !('' === (string) $old && '' === (string) $new);
    }

    private function isEmpty(mixed $value): bool
    {
        if (null === $value || '' === $value) {
            return true;
        }

        $data = StringUtil::deserialize($value);

        return \is_array($data) && [] === array_filter($data, static fn (mixed $v): bool => null !== $v && '' !== $v);
    }
}
