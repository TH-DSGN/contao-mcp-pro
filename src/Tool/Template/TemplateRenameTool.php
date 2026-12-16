<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Template;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\TemplateWriter;

final class TemplateRenameTool implements ToolInterface
{
    public function __construct(private readonly TemplateWriter $writer)
    {
    }

    public function getName(): string
    {
        return 'template_rename';
    }

    public function getDescription(): string
    {
        return 'Renames or moves a custom template within templates/. If records (customTpl, navigationTpl, the layout template, ...) or other templates (extends, include, $this->extend()) still use its identifier and no other template takes its place, it is refused with blocked_by_usage: name these usages to the user and ask before changing anything. Only administrators may change templates. Run with dry_run first.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'path' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Current path below templates/, from template_list.'],
                'new_path' => ['type' => 'string', 'maxLength' => 255, 'description' => 'New path below templates/ with the same kind of extension, e.g. "content_element/text/teaser.html.twig".'],
                'dry_run' => WriteSchema::DRY_RUN,
                'ignore_references' => WriteSchema::IGNORE_REFERENCES,
            ],
            'required' => ['path', 'new_path'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Rename template', readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        return $this->writer->rename((string) ($arguments['path'] ?? ''), (string) ($arguments['new_path'] ?? ''), $context, (bool) ($arguments['dry_run'] ?? false), (bool) ($arguments['ignore_references'] ?? false));
    }
}
