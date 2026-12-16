<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Content;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;

final class ContentUpdateTool implements ToolInterface
{
    public function __construct(
        private readonly ContentFields $content,
        private readonly RecordWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'content_update';
    }

    public function getDescription(): string
    {
        return 'Changes fields of a content element, e.g. text, headline, image or "invisible". Only the passed fields are changed; each save creates a version. Read the current values with content_get; for a small text change use content_patch.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Content element ID.'],
                'fields' => WriteSchema::fields('tl_content', 'content_get', ContentFields::SCHEMA),
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['id', 'fields'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Update content element', readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $id = (int) ($arguments['id'] ?? 0);
        $this->content->fetch($id);

        return WriteSchema::response($this->writer->update('tl_content', $id, WriteSchema::fieldsArgument($arguments), $context, (bool) ($arguments['dry_run'] ?? false)));
    }
}
