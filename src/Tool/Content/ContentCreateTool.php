<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Content;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;

final class ContentCreateTool implements ToolInterface
{
    public function __construct(
        private readonly ContentFields $content,
        private readonly RecordWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'content_create';
    }

    public function getDescription(): string
    {
        return 'Creates a content element in an article (or news item, event, parent element). Pass the type and its fields, e.g. {"type": "text", "headline": {"value": "Welcome", "unit": "h2"}, "text": "<p>…</p>"}. Elements are visible unless "invisible" is true. Find the article with article_list and the order with content_list; check the result with page_preview. Use content_create_tree for several elements.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'parent_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'ID of the parent (article, news item, event or element).'],
                'parent_table' => ContentFields::PARENT_TABLE,
                'position' => WriteSchema::position('elements of the parent'),
                'fields' => WriteSchema::fields('tl_content', 'content_get', ContentFields::SCHEMA),
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['parent_id', 'fields'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Create content element', readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        [$ptable, $pid] = $this->content->parent($arguments);
        $fields = WriteSchema::fieldsArgument($arguments);

        if (!\is_string($fields['type'] ?? null) || '' === $fields['type']) {
            throw new ToolException(ErrorCode::ValidationFailed, 'New content elements need a "type".', 'Example: {"type": "text", "text": "<p>Hello</p>"}.');
        }

        return WriteSchema::response($this->writer->create('tl_content', ['pid' => $pid, 'ptable' => $ptable], $fields, $context, (bool) ($arguments['dry_run'] ?? false), WriteSchema::positionArgument($arguments)));
    }
}
