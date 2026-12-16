<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Template;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\TemplateWriter;

final class TemplateWriteTool implements ToolInterface
{
    public function __construct(private readonly TemplateWriter $writer)
    {
    }

    public function getName(): string
    {
        return 'template_write';
    }

    public function getDescription(): string
    {
        return 'Creates or overwrites a custom template below templates/. The previous version is backed up first (see template_backup_list, template_backup_restore), the Twig or PHP syntax is checked before writing, and the template cache is refreshed. To customize a template of Contao, read it with template_get and prefer {% extends "@Contao/<identifier>.html.twig" %} with only the changed blocks. A new variant for content elements or modules (e.g. "content_element/text/highlight.html.twig") becomes selectable as custom template (customTpl). Only administrators may change templates. Run with dry_run first.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'path' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Path below templates/, e.g. "content_element/text/highlight.html.twig", "mytheme/fe_page.html5".'],
                'content' => ['type' => 'string', 'description' => 'The complete template source.'],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['path', 'content'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Write template', readOnlyHint: false, destructiveHint: true, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        return $this->writer->write((string) ($arguments['path'] ?? ''), (string) ($arguments['content'] ?? ''), $context, (bool) ($arguments['dry_run'] ?? false));
    }
}
