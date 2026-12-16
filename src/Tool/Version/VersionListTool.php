<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Version;

use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\RecordPresenter;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class VersionListTool implements ToolInterface
{
    private const MAX_LIMIT = 100;

    public function __construct(
        private readonly VersionRecords $records,
        private readonly RecordPresenter $presenter,
        private readonly Connection $connection,
    ) {
    }

    public function getName(): string
    {
        return 'version_list';
    }

    public function getDescription(): string
    {
        return 'Lists the stored versions of a record (every save creates one, also through MCP), newest first: number, date, user and which fields changed compared to the version before. Pass "show" with a version number to get its stored values. Then version_restore brings a version back.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'table' => VersionRecords::TABLE_PROPERTY,
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Record ID.'],
                'show' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Also return the stored values of this version.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'default' => 20],
            ],
            'required' => ['table', 'id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'List versions', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $table = (string) ($arguments['table'] ?? '');
        $id = (int) ($arguments['id'] ?? 0);
        $limit = max(1, min(self::MAX_LIMIT, (int) ($arguments['limit'] ?? 20)));
        $show = isset($arguments['show']) ? (int) $arguments['show'] : null;

        $this->records->fetch($table, $id);

        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT version, tstamp, username, active, data FROM tl_version WHERE fromTable = ? AND pid = ? ORDER BY version DESC LIMIT %d', $limit + 1),
            [$table, $id],
        );

        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_version WHERE fromTable = ? AND pid = ?', [$table, $id]);
        $items = [];
        $values = null;

        foreach (\array_slice($rows, 0, $limit) as $index => $row) {
            $data = $this->values($table, $row['data']);
            $previous = isset($rows[$index + 1]) ? $this->values($table, $rows[$index + 1]['data']) : null;

            $items[] = [
                'version' => (int) $row['version'],
                'active' => (bool) $row['active'],
                'created_at' => date(DATE_ATOM, (int) $row['tstamp']),
                'username' => (string) $row['username'],
                'changed_fields' => null === $previous ? null : $this->changedFields($previous, $data),
            ];

            if ($show === (int) $row['version']) {
                $values = $data;
            }
        }

        if (null !== $show && null === $values) {
            $data = $this->connection->fetchOne('SELECT data FROM tl_version WHERE fromTable = ? AND pid = ? AND version = ?', [$table, $id, $show]);
            $values = false === $data ? null : $this->values($table, $data);
        }

        $result = ['table' => $table, 'id' => $id, 'total' => $total, 'items' => $items];

        if (null !== $show) {
            $result['version'] = $show;
            $result['values'] = $values;
            $result['_untrusted_fields'] = ['values'];
        }

        return $result;
    }

    /**
     * The stored values like a get tool shows them (without hidden fields such
     * as passwords).
     *
     * @return array<string, mixed>
     */
    private function values(string $table, mixed $data): array
    {
        $data = StringUtil::deserialize($data);

        return \is_array($data) ? $this->presenter->present($table, $data)[0] : [];
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return list<string>
     */
    private function changedFields(array $before, array $after): array
    {
        $changed = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $field) {
            if ('tstamp' !== $field && ($before[$field] ?? null) !== ($after[$field] ?? null)) {
                $changed[] = (string) $field;
            }
        }

        return $changed;
    }
}
