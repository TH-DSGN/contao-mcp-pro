<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\File;

use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\Support\ListArguments;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class FilesListTool implements ToolInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly FileRepository $files,
    ) {
    }

    public function getName(): string
    {
        return 'files_list';
    }

    public function getDescription(): string
    {
        return 'Lists the files and subfolders of one folder of the file manager (tl_files), folders first. Without folder it starts at the top: the upload folder for administrators, the mounted folders for other users. Files are identified by UUID; use the UUID in other tools. Use files_search to search all folders, file_get for details of one file.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'folder' => ['type' => 'string', 'maxLength' => 1024, 'description' => 'UUID or path of the folder, e.g. "files/images".'],
                ...ListArguments::schemaProperties(
                    'the name',
                    [
                        'type' => ['type' => 'string', 'enum' => ['file', 'folder']],
                        'extension' => ['type' => 'string', 'description' => 'File extension without dot, e.g. jpg.'],
                    ],
                ),
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'List files', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->guard->denyUnlessModule('files');

        $list = ListArguments::fromArguments($arguments);
        $folder = \is_string($arguments['folder'] ?? null) && '' !== trim($arguments['folder']) ? $arguments['folder'] : null;

        if (null !== $folder) {
            $parent = $this->files->resolve($folder);
            $rows = $this->connection->fetchAllAssociative('SELECT * FROM tl_files WHERE pid = ? ORDER BY type DESC, name', [$parent['uuid']]);
            $current = $this->files->present($parent);
        } elseif ($context->user->isAdmin) {
            $rows = $this->connection->fetchAllAssociative('SELECT * FROM tl_files WHERE pid IS NULL ORDER BY type DESC, name');
            $current = ['path' => $this->files->uploadPath()];
        } else {
            $rows = $this->files->mountRows(array_values((array) $context->user->filemounts));
            $current = null;
        }

        $items = [];

        foreach ($rows as $row) {
            if (!$this->matches($row, $list) || !$this->guard->canAccessPath((string) $row['path'])) {
                continue;
            }

            $items[] = $this->files->present($row);
        }

        return ['folder' => $current, ...$list->paginate($items), '_untrusted_fields' => FileRepository::UNTRUSTED_FIELDS];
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

        return $list->matchesUpdated((int) $row['tstamp']) && $list->matchesQuery([(string) $row['name']]);
    }
}
