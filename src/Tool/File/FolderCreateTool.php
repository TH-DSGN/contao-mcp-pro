<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\File;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\FileWriter;

final class FolderCreateTool implements ToolInterface
{
    public function __construct(
        private readonly FileRepository $repository,
        private readonly FileWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'folder_create';
    }

    public function getDescription(): string
    {
        return 'Creates a folder in the file manager. Find the parent folder with files_list; upload files into it with file_upload.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'parent' => ['type' => 'string', 'description' => 'UUID or path of the parent folder; default: the upload folder ("files").'],
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Folder name (special characters are replaced like in the back end).'],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['name'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Create folder', readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $parent = $this->repository->folderPath((string) ($arguments['parent'] ?? $this->repository->uploadPath()));
        $dryRun = (bool) ($arguments['dry_run'] ?? false);
        $path = $this->writer->createFolder($parent, (string) ($arguments['name'] ?? ''), $context, $dryRun);

        return [...$this->repository->result($path, $dryRun), 'dry_run' => $dryRun];
    }
}
