<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Content;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Columns\ColumnWrappers;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;

final class ContentDeleteTool implements ToolInterface
{
    public function __construct(
        private readonly ContentFields $content,
        private readonly RecordWriter $writer,
        private readonly ColumnWrappers|null $columns = null,
    ) {
    }

    public function getName(): string
    {
        return 'content_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a content element (and nested elements). It is stored in the back end undo list ("Restore"). To only hide an element, use content_update with "invisible": true. If other records, insert tags or files point to it, it is refused with blocked_by_usage: name the usages to the user and ask before changing anything.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Content element ID.'],
                'dry_run' => WriteSchema::DRY_RUN,
                'ignore_references' => WriteSchema::IGNORE_REFERENCES,
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Delete content element', readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $id = (int) ($arguments['id'] ?? 0);
        $row = $this->content->fetch($id);
        $problem = $this->columns?->isWrapper((string) $row['type']) ? $this->columns->problem((string) $row['ptable'], (int) $row['pid'], $id) : null;

        $response = WriteSchema::response($this->writer->delete('tl_content', $id, $context, (bool) ($arguments['dry_run'] ?? false), (bool) ($arguments['ignore_references'] ?? false)));

        return null === $problem ? $response : [...$response, 'warning' => \sprintf('Columns incomplete after this: %s. Also delete the matching start or stop element.', $problem)];
    }
}
