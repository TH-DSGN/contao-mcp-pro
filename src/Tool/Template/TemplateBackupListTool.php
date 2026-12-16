<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Template;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\ListArguments;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\TemplateWriter;

final class TemplateBackupListTool implements ToolInterface
{
    public function __construct(
        private readonly TemplateRepository $repository,
        private readonly TemplateWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'template_backup_list';
    }

    public function getDescription(): string
    {
        return 'Lists the backups template_write made before changing a template (the newest 20 per template), newest first. Restore one with template_backup_restore.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'path' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Only backups of this template, e.g. "templates/content_element/text.html.twig".'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => ListArguments::MAX_LIMIT, 'default' => ListArguments::DEFAULT_LIMIT],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'List template backups', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->repository->denyUnlessAnyAccess();

        $path = isset($arguments['path']) && '' !== (string) $arguments['path'] ? $this->repository->customPath((string) $arguments['path']) : null;
        $backups = array_values(array_filter($this->writer->backups($path), fn (array $backup): bool => $this->repository->canAccess($backup['path'], 'read')));

        return ListArguments::fromArguments($arguments)->paginate($backups);
    }
}
