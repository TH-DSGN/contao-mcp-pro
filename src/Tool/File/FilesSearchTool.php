<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\File;

use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\Support\ListArguments;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class FilesSearchTool implements ToolInterface
{
    private const MAX_SCAN = 5000;

    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly FileRepository $files,
    ) {
    }

    public function getName(): string
    {
        return 'files_search';
    }

    public function getDescription(): string
    {
        return 'Searches files and folders in all folders the user may access, by name, path and metadata (title, alt text, caption). Optionally limited to one folder and a file extension. Returns UUIDs for use in other tools; call file_get for details.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'folder' => ['type' => 'string', 'maxLength' => 1024, 'description' => 'Only search inside this folder (UUID or path).'],
                ...ListArguments::schemaProperties(
                    'name, path and metadata',
                    [
                        'type' => ['type' => 'string', 'enum' => ['file', 'folder']],
                        'extension' => ['type' => 'string', 'description' => 'File extension without dot, e.g. pdf.'],
                    ],
                ),
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Search files', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->guard->denyUnlessModule('files');

        $list = ListArguments::fromArguments($arguments);
        $prefix = null;

        if (\is_string($arguments['folder'] ?? null) && '' !== trim($arguments['folder'])) {
            $prefix = (string) $this->files->resolve($arguments['folder'])['path'].'/';
        }

        $sql = 'SELECT * FROM tl_files';
        $params = [];
        $where = [];

        if (null !== $prefix) {
            $where[] = 'path LIKE ?';
            $params[] = addcslashes($prefix, '%_\\').'%';
        }

        if (null !== $list->q) {
            $where[] = '(name LIKE ? OR path LIKE ? OR meta LIKE ?)';
            $like = '%'.addcslashes($list->q, '%_\\').'%';
            array_push($params, $like, $like, $like);
        }

        if ([] !== $where) {
            $sql .= ' WHERE '.implode(' AND ', $where);
        }

        $rows = $this->connection->fetchAllAssociative($sql.' ORDER BY path LIMIT '.(self::MAX_SCAN + 1), $params);
        $truncated = \count($rows) > self::MAX_SCAN;
        $rows = \array_slice($rows, 0, self::MAX_SCAN);
        $items = [];

        foreach ($rows as $row) {
            if (!$this->matches($row, $list) || !$this->guard->canAccessPath((string) $row['path'])) {
                continue;
            }

            $items[] = $this->files->present($row);
        }

        return [
            ...$list->paginate($items),
            'truncated' => $truncated,
            ...($truncated ? ['hint' => 'Only the first '.self::MAX_SCAN.' matches were checked. Narrow the search with q, folder or filters.'] : []),
            '_untrusted_fields' => FileRepository::UNTRUSTED_FIELDS,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function matches(array $row, ListArguments $list): bool
    {
        $filters = $list->filters;

        if (isset($filters['type']) && $row['type'] !== $filters['type']) {
            return false;
        }

        if (isset($filters['extension']) && strtolower((string) $row['extension']) !== strtolower(ltrim((string) $filters['extension'], '.'))) {
            return false;
        }

        return $list->matchesUpdated((int) $row['tstamp']);
    }
}
