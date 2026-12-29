<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Usage;

use Contao\CoreBundle\Config\ResourceFinderInterface;
use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;
use Symfony\Contracts\Service\ResetInterface;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\Support\Relations;

/**
 * Finds what points to records or files: reference fields derived from the DCA
 * (including fields of extensions), insert tags and file paths in text columns,
 * and paths in style sheets and templates. Only references that would break are
 * reported: permission settings, history tables and records that are deleted
 * together with the target are ignored.
 */
class UsageFinder implements ResetInterface
{
    /**
     * Tables that only keep history or permission settings; a dangling ID there
     * breaks nothing.
     */
    private const IGNORED_TABLES = [
        'tl_crawl_queue',
        'tl_cron_job',
        // Isotope: carts and orders keep copies of the data, the categories of a product
        // are found through its "pages" field
        'tl_iso_order_document',
        'tl_iso_order_transaction',
        'tl_iso_order_transaction_event',
        'tl_iso_product_category',
        'tl_iso_product_collection',
        'tl_iso_product_collection_item',
        'tl_iso_product_collection_log',
        'tl_lead',
        'tl_lead_data',
        'tl_lead_export',
        'tl_log',
        'tl_mcp_activity',
        'tl_mcp_oauth_client',
        'tl_mcp_oauth_token',
        'tl_mcp_token',
        'tl_message_queue',
        'tl_opt_in',
        'tl_opt_in_related',
        'tl_search',
        'tl_search_index',
        'tl_search_term',
        'tl_trusted_device',
        'tl_undo',
        'tl_user',
        'tl_user_group',
        'tl_version',
    ];

    /**
     * References without a DCA marker (no foreignKey, relation or picker).
     */
    private const EXTRA_REFERENCES = [
        'tl_form' => ['nc_notification' => ['tl_nc_notification', 'ids']],
        'tl_content' => [
            'nodes' => ['tl_node', 'ids'],
            'rsts_id' => ['tl_rocksolid_slider', 'ids'],
            'rsts_import_settings_from' => ['tl_module', 'ids'],
        ],
        'tl_module' => [
            'nodes' => ['tl_node', 'ids'],
            'rsts_id' => ['tl_rocksolid_slider', 'ids'],
            'rsts_import_settings_from' => ['tl_module', 'ids'],
            'nc_notification' => ['tl_nc_notification', 'ids'],
            'nc_activation_notification' => ['tl_nc_notification', 'ids'],
        ],
        'tl_layout' => ['modules' => ['tl_module', 'module_wizard']],
    ];

    /**
     * Insert tags that take the ID or alias of a record.
     */
    private const INSERT_TAGS = [
        'tl_page' => ['link', 'link_url', 'link_title', 'link_name', 'link_open'],
        'tl_article' => ['article', 'article_url', 'article_title', 'article_open', 'insert_article'],
        'tl_content' => ['insert_content'],
        'tl_module' => ['insert_module'],
        'tl_form' => ['insert_form'],
        'tl_news' => ['news', 'news_url', 'news_title', 'news_open', 'news_teaser'],
        'tl_calendar_events' => ['event', 'event_url', 'event_title', 'event_open', 'event_teaser'],
        'tl_faq' => ['faq', 'faq_url', 'faq_title', 'faq_open'],
        'tl_node' => self::LIST_INSERT_TAGS,
        'tl_files' => ['file', 'image', 'picture', 'figure'],
    ];

    /**
     * Insert tags that take a comma-separated list.
     */
    private const LIST_INSERT_TAGS = ['insert_node', 'insert_nodes'];

    private const TEXT_INPUT_TYPES = ['text', 'textarea', 'listWizard', 'tableWizard'];

    private const FILE_EXTENSIONS = ['css', 'scss', 'less', 'html5', 'twig', 'js'];

    private const MAX_FILE_SIZE = 1048576;

    /**
     * @var array<string, list<array{table: string, field: string, target: string, kind: string, column: string}>>|null
     */
    private array|null $references = null;

    /**
     * @var list<array{table: string, field: string}>|null
     */
    private array|null $textColumns = null;

    /**
     * @var array<string, array<string, string>>
     */
    private array $columnTypes = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly ResourceFinderInterface $resourceFinder,
        private readonly string $projectDir,
        private readonly string $uploadPath,
        private readonly Relations|null $relations = null,
    ) {
    }

    /**
     * References to the given records, e.g. a page and its subpages that are about to
     * be deleted. References from these records themselves are not reported.
     *
     * @param array<string, list<int>> $targets table => IDs
     *
     * @return list<Usage>
     */
    public function findRecords(array $targets): array
    {
        $targets = array_filter($targets);
        $usages = [];

        foreach ($targets as $table => $ids) {
            foreach ($this->referencesTo($table) as $reference) {
                foreach ($this->findInColumn($reference, array_map('strval', $ids)) as [$row, $value]) {
                    $usages[] = $this->usage($reference['table'], $row, $reference['field'], 'field', $table, (int) $value);
                }
            }

            foreach ($this->findInsertTags($table, $ids) as $usage) {
                $usages[] = $usage;
            }
        }

        return $this->withoutTargets($usages, $targets);
    }

    /**
     * References to files or folders (with their contents): file picker fields,
     * insert tags and paths in text columns, and paths in style sheets and templates.
     *
     * @param list<array{uuid: string, path: string}> $files binary UUIDs and paths
     * @param list<string>                            $skip  paths whose own contents are not searched (the files being changed)
     *
     * @return list<Usage>
     */
    public function findFiles(array $files, array $skip = []): array
    {
        if ([] === $files) {
            return [];
        }

        $usages = [];
        $byUuid = [];

        foreach ($files as $file) {
            $byUuid[$file['uuid']] = $file['path'];
        }

        foreach ($this->referencesTo('tl_files') as $reference) {
            foreach ($this->findInColumn($reference, array_keys($byUuid)) as [$row, $value]) {
                $usages[] = $this->usage($reference['table'], $row, $reference['field'], 'field', 'tl_files', null, $byUuid[$value] ?? null);
            }
        }

        $needles = [];

        foreach ($files as $file) {
            $needles[$file['path']] = $file['path'];

            if ('' !== $file['uuid']) {
                $needles[StringUtil::binToUuid($file['uuid'])] = $file['path'];
            }
        }

        foreach ($this->findInText(array_keys($needles), true) as [$table, $row, $field, $needle]) {
            $usages[] = $this->usage($table, $row, $field, str_contains((string) $needle, '/') ? 'file_path' : 'insert_tag', 'tl_files', null, $needles[$needle]);
        }

        foreach ($this->findInFiles(array_map(static fn (array $file): string => $file['path'], $files), $skip) as [$path, $target]) {
            $usages[] = new Usage('file', null, null, $path, 'file_content', 'tl_files', null, $target, true);
        }

        return $this->unique($usages);
    }

    /**
     * References to a template identifier (e.g. "ce_text_custom" or
     * "content_element/text/highlight"): template fields of records (customTpl,
     * navigationTpl, layout template, ...) and other templates that extend, include
     * or embed it.
     *
     * @param list<string> $skip project-relative template paths whose contents are not searched
     *
     * @return list<Usage>
     */
    public function findTemplate(string $identifier, array $skip = []): array
    {
        $usages = [];

        foreach ($this->tables() as $table) {
            $columns = $this->columns($table);

            foreach ($this->dcaFields($table) as $field => $config) {
                if (!self::isTemplateField((string) $field) || !isset($columns[strtolower((string) $field)]) || !\in_array($this->columnTypes[$table][strtolower((string) $field)] ?? null, [Types::STRING, Types::TEXT, Types::BLOB], true)) {
                    continue;
                }

                $column = $this->connection->quoteIdentifier((string) $field);

                $rows = $this->connection->fetchAllAssociative(
                    \sprintf("SELECT * FROM %s WHERE %s = ? OR %s LIKE ? ESCAPE '!'", $table, $column, $column),
                    [$identifier, '%"'.self::escapeLike($identifier).'"%'],
                );

                foreach ($rows as $row) {
                    $value = StringUtil::deserialize($row[$field] ?? null);

                    if ($identifier === $value || (\is_array($value) && \in_array($identifier, $value, true))) {
                        $usages[] = $this->usage($table, $row, (string) $field, 'template', 'template', null, $identifier);
                    }
                }
            }
        }

        $root = $this->projectDir.'/templates';

        if (is_dir($root)) {
            $finder = (new Finder())->files()->in($root)->ignoreDotFiles(true)->size('<= '.self::MAX_FILE_SIZE)->name(['*.twig', '*.html5']);

            foreach ($finder as $file) {
                $relative = ltrim(str_replace('\\', '/', substr($file->getPathname(), \strlen($this->projectDir))), '/');

                if (!\in_array($relative, $skip, true) && self::referencesTemplate((string) file_get_contents($file->getPathname()), $identifier)) {
                    $usages[] = new Usage('file', null, null, $relative, 'template_reference', 'template', null, $identifier, true);
                }
            }
        }

        return $this->unique($usages);
    }

    /**
     * Fields that store a template name, e.g. customTpl, navigationTpl,
     * news_template, the layout template and the layout scripts.
     */
    public static function isTemplateField(string $field): bool
    {
        return 1 === preg_match('/(Tpl|_template)$/', $field) || \in_array($field, ['template', 'scripts', 'analytics'], true);
    }

    /**
     * Twig: "@Contao/<identifier>.html.twig" (also theme and bundle namespaces) in extends,
     * include, embed, use, import and from; PHP: $this->extend() and $this->insert().
     */
    public static function referencesTemplate(string $contents, string $identifier): bool
    {
        $quoted = preg_quote($identifier, '~');

        return 1 === preg_match('~(["\'])@Contao(?:_[A-Za-z0-9_]+)?/'.$quoted.'\.[a-z0-9.]+\1~', $contents)
            || 1 === preg_match('~->(?:extend|insert)\(\s*(["\'])'.$quoted.'\1~', $contents);
    }

    public function reset(): void
    {
        $this->references = null;
        $this->textColumns = null;
        $this->columnTypes = [];
    }

    /**
     * @param list<Usage> $usages
     */
    public static function describe(array $usages, int $max = 10): string
    {
        $parts = array_map(static fn (Usage $usage): string => $usage->describe(), \array_slice($usages, 0, $max));

        if (\count($usages) > $max) {
            $parts[] = \sprintf('%d more', \count($usages) - $max);
        }

        return implode('; ', $parts);
    }

    /**
     * @return list<array{table: string, field: string, target: string, kind: string, column: string}>
     */
    private function referencesTo(string $target): array
    {
        if (null === $this->references) {
            $this->references = [];

            foreach ($this->tables() as $table) {
                foreach ($this->dcaFields($table) as $field => $config) {
                    $relation = $this->relations?->relation($table, $field);

                    if (null !== $relation) {
                        $this->references[$relation['related_table']][] = ['table' => $table, 'field' => $field, 'target' => $relation['related_table'], 'kind' => 'relation', 'column' => $relation['related_field']];

                        continue;
                    }

                    $reference = $this->referenceOf($table, $field, $config);

                    if (null !== $reference && null !== ($this->columns($table)[strtolower($field)] ?? null)) {
                        $this->references[$reference[0]][] = ['table' => $table, 'field' => $field, 'target' => $reference[0], 'kind' => $reference[1], 'column' => $this->columns($table)[strtolower($field)]];
                    }
                }
            }
        }

        return $this->references[$target] ?? [];
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array{0: string, 1: string}|null target table and value kind
     */
    private function referenceOf(string $table, string $field, array $config): array|null
    {
        if (isset(self::EXTRA_REFERENCES[$table][$field])) {
            return self::EXTRA_REFERENCES[$table][$field];
        }

        // Child records are deleted together with their parent
        if ('pid' === $field || !\array_key_exists('sql', $config)) {
            return null;
        }

        $inputType = $config['inputType'] ?? null;

        if ('pageTree' === $inputType) {
            return ['tl_page', 'ids'];
        }

        if ('fileTree' === $inputType) {
            return ['tl_files', 'ids'];
        }

        if ('imageSize' === $inputType) {
            return ['tl_image_size', 'image_size'];
        }

        if (\is_string($config['foreignKey'] ?? null) && str_contains($config['foreignKey'], '.')) {
            return [explode('.', $config['foreignKey'], 2)[0], 'ids'];
        }

        if (\is_string($config['relation']['table'] ?? null)) {
            return [$config['relation']['table'], 'ids'];
        }

        return null;
    }

    /**
     * Rows whose column holds one of the values, with the value found.
     *
     * @param array{table: string, field: string, target: string, kind: string, column: string} $reference
     * @param list<string>                                                                      $values
     *
     * @return \Generator<array{0: array<string, mixed>, 1: string}>
     */
    private function findInColumn(array $reference, array $values): \Generator
    {
        if ([] === $values) {
            return;
        }

        $table = $reference['table'];

        if ('relation' === $reference['kind']) {
            yield from $this->relations?->findReferences($table, $reference['field'], $values) ?? [];

            return;
        }

        $column = $this->connection->quoteIdentifier($reference['field']);
        $type = $this->columnTypes[$table][strtolower($reference['field'])] ?? Types::STRING;

        if ('ids' === $reference['kind'] && \in_array($type, [Types::INTEGER, Types::SMALLINT, Types::BIGINT, Types::BOOLEAN, Types::BINARY], true)) {
            $placeholders = implode(', ', array_fill(0, \count($values), '?'));

            foreach ($this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %s WHERE %s IN (%s)', $table, $column, $placeholders), $values) as $row) {
                yield [$row, (string) $row[$reference['field']]];
            }

            return;
        }

        $conditions = [];
        $parameters = [];

        foreach ($values as $value) {
            $conditions[] = \sprintf("%s LIKE ? ESCAPE '!'", $column);
            $parameters[] = '%'.self::escapeLike($value).'%';
        }

        $sql = \sprintf('SELECT * FROM %s WHERE %s', $table, implode(' OR ', $conditions));

        foreach ($this->connection->fetchAllAssociative($sql, $parameters) as $row) {
            foreach (self::extract($reference['kind'], $row[$reference['field']] ?? null) as $found) {
                if (\in_array($found, $values, true)) {
                    yield [$row, $found];
                }
            }
        }
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /**
     * The referenced values of a stored field value.
     *
     * @return list<string>
     */
    public static function extract(string $kind, mixed $value): array
    {
        if (null === $value || '' === $value) {
            return [];
        }

        $data = StringUtil::deserialize($value);

        if ('module_wizard' === $kind) {
            return \is_array($data) ? array_values(array_map(static fn (mixed $row): string => (string) ($row['mod'] ?? ''), array_filter($data, \is_array(...)))) : [];
        }

        if ('image_size' === $kind) {
            return \is_array($data) && is_numeric($data[2] ?? null) ? [(string) $data[2]] : [];
        }

        if (!\is_array($data)) {
            return array_map('trim', explode(',', (string) $data));
        }

        return array_values(array_map('strval', array_filter($data, is_scalar(...))));
    }

    /**
     * @param list<int> $ids
     *
     * @return list<Usage>
     */
    private function findInsertTags(string $table, array $ids): array
    {
        $tags = self::INSERT_TAGS[$table] ?? [];

        if ([] === $tags || 'tl_files' === $table || [] === $ids) {
            return [];
        }

        // Insert tags may use the alias instead of the ID
        $keys = [];

        foreach ($ids as $id) {
            $keys[(string) $id] = $id;
        }

        if (null !== ($this->columns($table)['alias'] ?? null)) {
            foreach ($this->connection->fetchAllAssociative(\sprintf('SELECT id, alias FROM %s WHERE id IN (%s)', $table, implode(',', array_map('intval', $ids)))) as $row) {
                if ('' !== (string) $row['alias']) {
                    $keys[(string) $row['alias']] = (int) $row['id'];
                }
            }
        }

        $needles = [];

        foreach ($tags as $tag) {
            foreach ($keys as $key => $id) {
                $needles['{{'.$tag.'::'.$key] = $id;
            }
        }

        $usages = [];

        foreach ($this->findInText(array_keys($needles), false) as [$sourceTable, $row, $field, $needle]) {
            $usages[] = $this->usage($sourceTable, $row, $field, 'insert_tag', $table, $needles[$needle]);
        }

        return $usages;
    }

    /**
     * Text columns that contain one of the needles. Insert tag needles must end there
     * (followed by "}}", "|" or "::").
     *
     * @param list<string> $needles
     *
     * @return \Generator<array{0: string, 1: array<string, mixed>, 2: string, 3: string}>
     */
    private function findInText(array $needles, bool $paths): \Generator
    {
        if ([] === $needles) {
            return;
        }

        foreach ($this->textColumns() as ['table' => $table, 'field' => $field]) {
            $column = $this->connection->quoteIdentifier($field);
            $conditions = [];
            $parameters = [];

            foreach ($needles as $needle) {
                $conditions[] = \sprintf("%s LIKE ? ESCAPE '!'", $column);
                [$prefix, $value] = self::splitListTag((string) $needle) ?? [(string) $needle, null];
                $parameters[] = '%'.self::escapeLike($prefix).'%'.(null === $value ? '' : self::escapeLike($value).'%');
            }

            foreach ($this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %s WHERE %s', $table, implode(' OR ', $conditions)), $parameters) as $row) {
                $text = (string) $row[$field];

                foreach ($needles as $needle) {
                    if (self::containsReference($text, (string) $needle, $paths)) {
                        yield [$table, $row, $field, (string) $needle];
                    }
                }
            }
        }
    }

    /**
     * "{{insert_nodes::5" => ["{{insert_nodes::", "5"], null for other needles.
     *
     * @return array{0: string, 1: string}|null
     */
    private static function splitListTag(string $needle): array|null
    {
        foreach (self::LIST_INSERT_TAGS as $tag) {
            $prefix = '{{'.$tag.'::';

            if (str_starts_with($needle, $prefix)) {
                return [$prefix, substr($needle, \strlen($prefix))];
            }
        }

        return null;
    }

    /**
     * Whether the text contains the needle as a whole reference: an insert tag argument
     * ends with "}}", "|" or "::"; a path is not followed by more path characters.
     */
    public static function containsReference(string $text, string $needle, bool $paths): bool
    {
        $quoted = preg_quote($needle, '/');

        if (null !== $list = self::splitListTag($needle)) {
            return 1 === preg_match('/'.preg_quote($list[0], '/').'(?:[^}|:]*,)?\s*'.preg_quote($list[1], '/').'\s*(?:}}|\||::|,)/', $text);
        }

        if (str_starts_with($needle, '{{')) {
            return 1 === preg_match('/'.$quoted.'(?:}}|\||::)/', $text);
        }

        if (!$paths) {
            return false;
        }

        // A leading slash is fine ("/files/a.jpg"), a longer path is not ("x/files/a.jpg")
        $before = '(?<![\w.-])(?<!\w\/)';

        return 1 === preg_match('/'.$before.$quoted.'(?![\w.-]|\/\w)/', $text)
            || (str_contains($needle, '/') && 1 === preg_match('/'.$before.$quoted.'\/\w/', $text));
    }

    /**
     * Style sheets, scripts and templates that contain one of the paths.
     *
     * @param list<string> $paths
     * @param list<string> $skip
     *
     * @return \Generator<array{0: string, 1: string}>
     */
    private function findInFiles(array $paths, array $skip): \Generator
    {
        $roots = array_filter([$this->projectDir.'/'.$this->uploadPath, $this->projectDir.'/templates'], is_dir(...));

        if ([] === $roots) {
            return;
        }

        $finder = (new Finder())->files()->in($roots)->ignoreDotFiles(true)->size('<= '.self::MAX_FILE_SIZE)
            ->filter(static fn (SplFileInfo $file): bool => \in_array(strtolower($file->getExtension()), self::FILE_EXTENSIONS, true))
        ;

        foreach ($finder as $file) {
            $relative = ltrim(str_replace('\\', '/', substr($file->getPathname(), \strlen($this->projectDir))), '/');

            if (\in_array($relative, $skip, true) || array_filter($skip, static fn (string $s): bool => str_starts_with($relative, $s.'/'))) {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());

            foreach ($paths as $path) {
                // Style sheets often refer to files relative to the upload folder
                $short = substr($path, \strlen($this->uploadPath) + 1);

                if (self::containsReference($contents, $path, true) || ('' !== $short && str_contains($short, '/') && self::containsReference($contents, $short, true))) {
                    yield [$relative, $path];
                }
            }
        }
    }

    /**
     * @return list<array{table: string, field: string}>
     */
    private function textColumns(): array
    {
        if (null === $this->textColumns) {
            $this->textColumns = [];

            foreach ($this->tables() as $table) {
                foreach ($this->dcaFields($table) as $field => $config) {
                    $isText = \in_array($config['inputType'] ?? null, self::TEXT_INPUT_TYPES, true) || ($config['eval']['rte'] ?? false);
                    $type = $this->columnTypes[$table][strtolower($field)] ?? null;

                    if ($isText && \in_array($type, [Types::STRING, Types::TEXT, Types::BLOB], true) && null !== ($this->columns($table)[strtolower($field)] ?? null)) {
                        $this->textColumns[] = ['table' => $table, 'field' => $field];
                    }
                }
            }
        }

        return $this->textColumns;
    }

    /**
     * Tables with a DCA and a database table.
     *
     * @return list<string>
     */
    private function tables(): array
    {
        $existing = array_map('strtolower', $this->connection->createSchemaManager()->listTableNames());
        $tables = [];

        foreach ($this->resourceFinder->findIn('dca')->depth(0)->files()->name('tl_*.php') as $file) {
            $table = $file->getBasename('.php');

            if (!\in_array($table, self::IGNORED_TABLES, true) && \in_array(strtolower($table), $existing, true)) {
                $tables[$table] = $table;
            }
        }

        ksort($tables);

        return array_values($tables);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function dcaFields(string $table): array
    {
        try {
            $this->guard->loadDca($table);
        } catch (\Throwable) {
            return [];
        }

        $fields = $GLOBALS['TL_DCA'][$table]['fields'] ?? [];

        return \is_array($fields) ? array_filter($fields, \is_array(...)) : [];
    }

    /**
     * @return array<string, string> lowercase name => name
     */
    private function columns(string $table): array
    {
        if (!isset($this->columnTypes[$table])) {
            $this->columnTypes[$table] = [];

            foreach ($this->connection->createSchemaManager()->listTableColumns($table) as $column) {
                $this->columnTypes[$table][strtolower($column->getName())] = self::typeName($column);
            }
        }

        $names = array_keys($this->columnTypes[$table]);

        return array_combine($names, $names);
    }

    private static function typeName(Column $column): string
    {
        $type = $column->getType();

        foreach ([Types::INTEGER, Types::SMALLINT, Types::BIGINT, Types::BOOLEAN, Types::BINARY, Types::BLOB, Types::TEXT, Types::STRING] as $name) {
            if (Type::getType($name)::class === $type::class) {
                return $name;
            }
        }

        return 'other';
    }

    /**
     * @param array<string, mixed> $row
     */
    private function usage(string $table, array $row, string $field, string $kind, string $targetTable, int|null $targetId, string|null $targetPath = null): Usage
    {
        $visible = $this->guard->canRead($table, $row);

        return new Usage($table, (int) $row['id'], $visible ? $this->label($table, $row) : null, $field, $kind, $targetTable, $targetId, $targetPath, $visible);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function label(string $table, array $row): string
    {
        $candidates = (array) ($GLOBALS['TL_DCA'][$table]['list']['label']['fields'] ?? []);

        foreach ([...$candidates, 'title', 'name', 'headline', 'question', 'alias', 'username', 'email', 'type'] as $field) {
            if (!\is_string($field) || !isset($row[$field]) || '' === (string) $row[$field]) {
                continue;
            }

            $value = StringUtil::deserialize($row[$field]);
            $value = \is_array($value) ? (string) ($value['value'] ?? '') : (string) $value;

            if ('' !== $value) {
                return mb_substr(strip_tags($value), 0, 80);
            }
        }

        return '';
    }

    /**
     * @param list<Usage>              $usages
     * @param array<string, list<int>> $targets
     *
     * @return list<Usage>
     */
    private function withoutTargets(array $usages, array $targets): array
    {
        $usages = array_filter($usages, static fn (Usage $usage): bool => null === $usage->id || !\in_array($usage->id, $targets[$usage->table] ?? [], true));

        return $this->unique(array_values($usages));
    }

    /**
     * @param list<Usage> $usages
     *
     * @return list<Usage>
     */
    private function unique(array $usages): array
    {
        $unique = [];

        foreach ($usages as $usage) {
            $unique[$usage->key()] = $usage;
        }

        return array_values($unique);
    }
}
