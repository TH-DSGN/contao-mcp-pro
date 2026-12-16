<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Version;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;

final class VersionRestoreTool implements ToolInterface
{
    public function __construct(
        private readonly VersionRecords $records,
        private readonly RecordWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'version_restore';
    }

    public function getDescription(): string
    {
        return 'Restores a stored version of a record (see version_list), like the version menu of the back end. Returns the fields that change. The other versions stay available, so a restore can be undone the same way. Not available for users and members. Run with dry_run first and show the changes to the user.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'table' => VersionRecords::TABLE_PROPERTY,
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Record ID.'],
                'version' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Version number from version_list.'],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['table', 'id', 'version'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Restore version', readOnlyHint: false, destructiveHint: true, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $table = (string) ($arguments['table'] ?? '');
        $id = (int) ($arguments['id'] ?? 0);

        $this->records->fetch($table, $id);

        return WriteSchema::response($this->writer->restoreVersion($table, $id, (int) ($arguments['version'] ?? 0), $context, (bool) ($arguments['dry_run'] ?? false)));
    }
}
