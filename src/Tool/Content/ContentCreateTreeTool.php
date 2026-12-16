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

final class ContentCreateTreeTool implements ToolInterface
{
    public const MAX_ELEMENTS = 100;

    private const MAX_DEPTH = 5;

    public function __construct(
        private readonly ContentFields $content,
        private readonly RecordWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'content_create_tree';
    }

    public function getDescription(): string
    {
        return 'Creates several content elements in one step, e.g. the whole content of a new page: all elements are validated and saved together, if one fails nothing is saved and the error names the element. "children" are nested elements of container types like "element_group". Run with dry_run first; check the result with page_preview. Max. '.self::MAX_ELEMENTS.' elements.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'parent_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'ID of the parent (article, news item, event or element).'],
                'parent_table' => ContentFields::PARENT_TABLE,
                'position' => WriteSchema::position('elements (for the first element)'),
                'elements' => ['type' => 'array', 'minItems' => 1, 'items' => ['$ref' => '#/$defs/element']],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['parent_id', 'elements'],
            'additionalProperties' => false,
            '$defs' => [
                'element' => [
                    'type' => 'object',
                    'properties' => [
                        'fields' => WriteSchema::fields('tl_content', 'content_get', ContentFields::SCHEMA),
                        'children' => ['type' => 'array', 'items' => ['$ref' => '#/$defs/element']],
                    ],
                    'required' => ['fields'],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Create content elements', readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        [$ptable, $pid] = $this->content->parent($arguments);
        $elements = $arguments['elements'] ?? null;
        $dryRun = (bool) ($arguments['dry_run'] ?? false);

        if (!\is_array($elements) || [] === $elements || !array_is_list($elements)) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Pass the elements as a list in "elements".');
        }

        $count = $this->count($elements, 1, 'elements');

        if ($count > self::MAX_ELEMENTS) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Too many elements (%d), the limit is %d.', $count, self::MAX_ELEMENTS), 'Split them into several calls.');
        }

        $position = WriteSchema::positionArgument($arguments);
        $tree = $this->writer->batch($dryRun, fn (): array => $this->create($elements, $ptable, $pid, $position, 'elements', $context, $dryRun));

        return ['dry_run' => $dryRun, 'created' => $count, 'elements' => $tree];
    }

    /**
     * @param list<mixed>                    $elements
     * @param array<string, int>|string|null $position
     *
     * @return list<array<string, mixed>>
     */
    private function create(array $elements, string $ptable, int $pid, array|string|null $position, string $path, ToolContext $context, bool $dryRun): array
    {
        $created = [];
        $previous = null;

        foreach ($elements as $i => $element) {
            $elementPath = $path.'['.$i.']';
            $fields = \is_array($element['fields'] ?? null) ? $element['fields'] : [];

            try {
                $result = $this->writer->create('tl_content', ['pid' => $pid, 'ptable' => $ptable], $fields, $context, $dryRun, null === $previous ? $position : ['after' => $previous]);
            } catch (ToolException $e) {
                throw new ToolException($e->errorCode, $elementPath.' ('.(string) ($fields['type'] ?? '?').'): '.$e->getMessage(), $e->hint, [...$e->details, 'path' => $elementPath], $e);
            }

            $previous = $result->id;
            $children = \is_array($element['children'] ?? null) ? array_values($element['children']) : [];

            $created[] = [
                'id' => $result->id,
                'type' => (string) $fields['type'],
                'children' => [] === $children ? [] : $this->create($children, 'tl_content', $result->id, null, $elementPath.'.children', $context, $dryRun),
            ];
        }

        return $created;
    }

    /**
     * @param array<mixed> $elements
     *
     * @throws ToolException
     */
    private function count(array $elements, int $depth, string $path): int
    {
        if ($depth > self::MAX_DEPTH) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Elements are nested deeper than %d levels (%s).', self::MAX_DEPTH, $path));
        }

        $count = 0;

        foreach ($elements as $i => $element) {
            if (!\is_array($element) || !\is_array($element['fields'] ?? null) || !\is_string($element['fields']['type'] ?? null)) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('%s[%s] needs "fields" with a "type".', $path, $i));
            }

            ++$count;

            if (\is_array($element['children'] ?? null)) {
                $count += $this->count($element['children'], $depth + 1, $path.'['.$i.'].children');
            }
        }

        return $count;
    }
}
