<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\File;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\FileWriter;

final class FileDeleteTool implements ToolInterface
{
    public function __construct(
        private readonly FileRepository $repository,
        private readonly FileWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'file_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a file or a folder with all its contents PERMANENTLY: the back end has no undo for files. Run with dry_run first to see what would be deleted, and make sure the file is no longer used on the website. If records, insert tags or files still use it, it is refused with blocked_by_usage: name the usages to the user and ask before changing anything.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'file' => ['type' => 'string', 'description' => 'UUID or path of the file or folder, e.g. "files/images/team.jpg".'],
                'dry_run' => WriteSchema::DRY_RUN,
                'ignore_references' => WriteSchema::IGNORE_REFERENCES,
            ],
            'required' => ['file'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Delete file', readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $row = $this->repository->resolve((string) ($arguments['file'] ?? ''));
        $dryRun = (bool) ($arguments['dry_run'] ?? false);
        $paths = $this->writer->delete((string) $row['path'], $context, $dryRun, (bool) ($arguments['ignore_references'] ?? false));

        return ['dry_run' => $dryRun, 'deleted' => $paths, 'deleted_count' => \count($paths), '_untrusted_fields' => ['deleted']];
    }
}
