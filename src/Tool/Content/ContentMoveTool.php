<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Content;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;

final class ContentMoveTool implements ToolInterface
{
    public function __construct(
        private readonly ContentFields $content,
        private readonly RecordWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'content_move';
    }

    public function getDescription(): string
    {
        return 'Moves a content element to another position and/or parent (article, news item, event or parent element). Find IDs with content_list.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Content element ID.'],
                'parent_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'New parent; omit to only change the position.'],
                'parent_table' => ContentFields::PARENT_TABLE,
                'position' => WriteSchema::position('elements of the parent'),
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Move content element', readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $id = (int) ($arguments['id'] ?? 0);
        $row = $this->content->fetch($id);
        $core = [];

        if (isset($arguments['parent_id'])) {
            [$ptable, $pid] = $this->content->parent(['parent_table' => $arguments['parent_table'] ?? $row['ptable'], ...$arguments]);
            $core = ['pid' => $pid, 'ptable' => $ptable];
        }

        return WriteSchema::response($this->writer->move('tl_content', $id, $core, $context, (bool) ($arguments['dry_run'] ?? false), WriteSchema::positionArgument($arguments)));
    }
}
