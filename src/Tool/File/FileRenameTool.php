<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\File;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\FileWriter;

final class FileRenameTool implements ToolInterface
{
    public function __construct(
        private readonly FileRepository $repository,
        private readonly FileWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'file_rename';
    }

    public function getDescription(): string
    {
        return 'Renames a file or folder in its folder. The UUID stays the same; links by path in texts do not follow. Special characters are replaced like in the back end, and a new extension must be an allowed upload type. If texts or files still use the old path, it is refused with blocked_by_usage: name them to the user and ask before changing anything.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'file' => ['type' => 'string', 'description' => 'UUID or path of the file or folder, e.g. "files/images/team.jpg".'],
                'new_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'New name including the extension, e.g. "team-2026.jpg".'],
                'dry_run' => WriteSchema::DRY_RUN,
                'ignore_references' => WriteSchema::IGNORE_REFERENCES,
            ],
            'required' => ['file', 'new_name'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Rename file', readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $row = $this->repository->resolve((string) ($arguments['file'] ?? ''));
        $dryRun = (bool) ($arguments['dry_run'] ?? false);
        $folder = \dirname((string) $row['path']);
        $path = $this->writer->move((string) $row['path'], $folder, (string) ($arguments['new_name'] ?? ''), $context, $dryRun, (bool) ($arguments['ignore_references'] ?? false));

        return [...$this->repository->result($path, $dryRun), 'old_path' => (string) $row['path'], 'dry_run' => $dryRun];
    }
}
