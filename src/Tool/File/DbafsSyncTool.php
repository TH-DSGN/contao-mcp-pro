<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\File;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\FileWriter;

final class DbafsSyncTool implements ToolInterface
{
    public function __construct(
        private readonly FileRepository $repository,
        private readonly FileWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'dbafs_sync';
    }

    public function getDescription(): string
    {
        return 'Synchronizes the file database (DBAFS) with the file system, e.g. after files were uploaded by FTP, so they get UUIDs and appear in files_list. Pass a folder to sync only that folder (required for non-administrators).';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'path' => ['type' => 'string', 'description' => 'Folder to synchronize, e.g. "files/images"; omit to synchronize everything (administrators only).'],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Synchronize file system', readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $path = null;

        if (isset($arguments['path']) && '' !== $arguments['path']) {
            $path = $this->repository->normalizePath((string) $arguments['path']);

            if (null === $path) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('"%s" is not a path inside the upload folder.', (string) $arguments['path']));
            }
        }

        $changes = $this->writer->sync($path, $context);

        return [...$changes, 'changed' => \count($changes['created']) + \count($changes['updated']) + \count($changes['deleted']), '_untrusted_fields' => ['created', 'updated', 'deleted']];
    }
}
