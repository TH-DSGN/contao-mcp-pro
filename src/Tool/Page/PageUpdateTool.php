<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Page;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;

final class PageUpdateTool implements ToolInterface
{
    public function __construct(
        private readonly PermissionGuard $guard,
        private readonly RecordWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'page_update';
    }

    public function getDescription(): string
    {
        return 'Changes settings of a page (tl_page), e.g. title, alias, SEO fields or "published". Only the passed fields are changed; each save creates a version. Read the current values with page_get first; move pages with page_move.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Page ID.'],
                'fields' => WriteSchema::fields('tl_page', 'page_get', PageFields::SCHEMA),
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['id', 'fields'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Update page', readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->guard->loadDca('tl_page');
        $this->guard->denyUnlessModule('page');

        return WriteSchema::response($this->writer->update('tl_page', (int) ($arguments['id'] ?? 0), WriteSchema::fieldsArgument($arguments), $context, (bool) ($arguments['dry_run'] ?? false)));
    }
}
