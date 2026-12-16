<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Template;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\TemplateWriter;

final class TemplateBackupRestoreTool implements ToolInterface
{
    public function __construct(private readonly TemplateWriter $writer)
    {
    }

    public function getName(): string
    {
        return 'template_backup_restore';
    }

    public function getDescription(): string
    {
        return 'Restores a template from a backup of template_backup_list. The current version is backed up first, so a restore can be undone the same way. Only administrators may change templates. Run with dry_run first.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'backup' => ['type' => 'string', 'maxLength' => 300, 'description' => 'The "backup" value from template_backup_list.'],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['backup'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Restore template backup', readOnlyHint: false, destructiveHint: true, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        return $this->writer->restore((string) ($arguments['backup'] ?? ''), $context, (bool) ($arguments['dry_run'] ?? false));
    }
}
