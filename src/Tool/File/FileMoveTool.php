<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\File;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\FileWriter;

final class FileMoveTool implements ToolInterface
{
    public function __construct(
        private readonly FileRepository $repository,
        private readonly FileWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'file_move';
    }

    public function getDescription(): string
    {
        return 'Moves a file or folder into another folder. The UUID stays the same, so elements that reference the file by UUID keep working; links by path in texts do not. Find the target with files_list. Use file_rename to change the name. If texts or files still use the old path, it is refused with blocked_by_usage: name them to the user and ask before changing anything.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'file' => ['type' => 'string', 'description' => 'UUID or path of the file or folder, e.g. "files/images/team.jpg".'],
                'target_folder' => ['type' => 'string', 'description' => 'UUID or path of the target folder.'],
                'dry_run' => WriteSchema::DRY_RUN,
                'ignore_references' => WriteSchema::IGNORE_REFERENCES,
            ],
            'required' => ['file', 'target_folder'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Move file', readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $row = $this->repository->resolve((string) ($arguments['file'] ?? ''));
        $target = $this->repository->folderPath((string) ($arguments['target_folder'] ?? ''));

        $dryRun = (bool) ($arguments['dry_run'] ?? false);
        $path = $this->writer->move((string) $row['path'], $target, (string) $row['name'], $context, $dryRun, (bool) ($arguments['ignore_references'] ?? false));

        return [...$this->repository->result($path, $dryRun), 'old_path' => (string) $row['path'], 'dry_run' => $dryRun];
    }
}
