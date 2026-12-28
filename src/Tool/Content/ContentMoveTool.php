<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Content;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Columns\ColumnWrappers;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;

final class ContentMoveTool implements ToolInterface
{
    public function __construct(
        private readonly ContentFields $content,
        private readonly RecordWriter $writer,
        private readonly ColumnWrappers|null $columns = null,
    ) {
    }

    public function getName(): string
    {
        return 'content_move';
    }

    public function getDescription(): string
    {
        return 'Moves a content element to another position and/or parent (article, news item, event, parent element, node or slide). Find IDs with content_list.';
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

        $dryRun = (bool) ($arguments['dry_run'] ?? false);
        $position = WriteSchema::positionArgument($arguments);
        $move = fn (): array => WriteSchema::response($this->writer->move('tl_content', $id, $core, $context, $dryRun, $position));

        $columns = $this->columns;

        if (!$columns?->isWrapper((string) $row['type'])) {
            return $move();
        }

        return $this->writer->batch(
            $dryRun,
            static function () use ($move, $row, $core, $columns): array {
                $response = $move();
                $problem = $columns->problem((string) $row['ptable'], (int) $row['pid']) ?? $columns->problem((string) ($core['ptable'] ?? $row['ptable']), (int) ($core['pid'] ?? $row['pid']));

                return null === $problem ? $response : [...$response, 'warning' => \sprintf('Columns incomplete after this: %s. Also move the matching start or stop element.', $problem)];
            },
        );
    }
}
