<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Content;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Columns\ColumnWrappers;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;
use ThDsgn\ContaoMcpBundle\Writer\WriteResult;

final class ContentCreateTool implements ToolInterface
{
    public function __construct(
        private readonly ContentFields $content,
        private readonly RecordWriter $writer,
        private readonly ColumnWrappers|null $columns = null,
    ) {
    }

    public function getName(): string
    {
        return 'content_create';
    }

    public function getDescription(): string
    {
        return 'Creates a content element in an article (or news item, event, parent element, node, slide). Pass the type and its fields, e.g. {"type": "text", "headline": {"value": "Welcome", "unit": "h2"}, "text": "<p>…</p>"}. Elements are visible unless "invisible" is true. Find the article with article_list and the order with content_list; check the result with page_preview. Use content_create_tree for several elements.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'parent_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'ID of the parent (article, news item, event, element, node or slide).'],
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

        $dryRun = (bool) ($arguments['dry_run'] ?? false);
        $position = WriteSchema::positionArgument($arguments);
        $create = fn (): WriteResult => $this->writer->create('tl_content', ['pid' => $pid, 'ptable' => $ptable], $fields, $context, $dryRun, $position);

        if (!$this->columns?->isWrapper($fields['type'])) {
            return WriteSchema::response($create());
        }

        return $this->writer->batch($dryRun, fn (): array => $this->createWrapper($create, $this->columns, $ptable, $pid, $fields['type'], $context, $dryRun));
    }

    /**
     * Start and stop elements of columns: a start element always gets its stop
     * element, a stop element without an open start element is refused.
     *
     * @param \Closure(): WriteResult $create
     *
     * @return array<string, mixed>
     *
     * @throws ToolException
     */
    private function createWrapper(\Closure $create, ColumnWrappers $columns, string $ptable, int $pid, string $type, ToolContext $context, bool $dryRun): array
    {
        $before = $columns->problem($ptable, $pid);
        $result = $create();
        $response = WriteSchema::response($result);

        if (null !== $stopType = $columns->stopOf($type)) {
            // Only complete what this element opens, not a gap that was closed by it
            $stopId = $columns->automaticStop($ptable, $pid, $result->id, $stopType);

            if (null === $stopId && null !== $columns->problem($ptable, $pid)) {
                $stopId = $this->writer->create('tl_content', ['pid' => $pid, 'ptable' => $ptable], ['type' => $stopType], $context, $dryRun, ['after' => $result->id])->id;
            }

            $response['stop_element_id'] = $stopId;
        }

        if (null === $before && null !== $problem = $columns->problem($ptable, $pid)) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The columns would be broken: %s.', $problem), 'Start elements already get their stop element. Use columns_create for a whole column set.');
        }

        return $response;
    }
}
