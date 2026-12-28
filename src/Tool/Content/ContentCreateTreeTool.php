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

final class ContentCreateTreeTool implements ToolInterface
{
    public const MAX_ELEMENTS = 100;

    private const MAX_DEPTH = 5;

    public function __construct(
        private readonly ContentFields $content,
        private readonly RecordWriter $writer,
        private readonly ColumnWrappers|null $columns = null,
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
                'parent_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'ID of the parent (article, news item, event, element, node or slide).'],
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

        return ['dry_run' => $dryRun, 'created' => self::created($tree), 'elements' => $tree];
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
        $open = [];
        $hasWrappers = [] !== array_filter($elements, fn (mixed $element): bool => $this->columns?->isWrapper((string) ($element['fields']['type'] ?? '')) ?? false);
        $problem = $hasWrappers ? $this->columns?->problem($ptable, $pid) : null;

        foreach ($elements as $i => $element) {
            // "path" is set by tools that build the list themselves, the schema does not
            // allow it
            $elementPath = \is_string($element['path'] ?? null) ? $element['path'] : $path.'['.$i.']';
            $fields = \is_array($element['fields'] ?? null) ? $element['fields'] : [];
            $type = (string) ($fields['type'] ?? '');
            $automatic = null;

            if ([] !== $open && $open[array_key_last($open)]['type'] === $type) {
                $automatic = array_pop($open)['id'];
            }

            try {
                // The extension has already added this stop element, a second one would break
                // the columns
                $result = match (true) {
                    null === $automatic => $this->writer->create('tl_content', ['pid' => $pid, 'ptable' => $ptable], $fields, $context, $dryRun, null === $previous ? $position : ['after' => $previous]),
                    1 === \count($fields) => new WriteResult('tl_content', $automatic, 'create', $dryRun),
                    default => $this->writer->update('tl_content', $automatic, array_diff_key($fields, ['type' => true]), $context, $dryRun),
                };
            } catch (ToolException $e) {
                throw new ToolException($e->errorCode, $elementPath.' ('.(string) ($fields['type'] ?? '?').'): '.$e->getMessage(), $e->hint, [...$e->details, 'path' => $elementPath], $e);
            }

            $previous = $result->id;

            if (null !== $stopType = $this->columns?->stopOf($type)) {
                $open[] = ['type' => $stopType, 'id' => $this->columns->automaticStop($ptable, $pid, $result->id, $stopType)];
            }

            $children = \is_array($element['children'] ?? null) ? array_values($element['children']) : [];

            $created[] = [
                'id' => $result->id,
                'type' => (string) $fields['type'],
                'children' => [] === $children ? [] : $this->create($children, 'tl_content', $result->id, null, $elementPath.'.children', $context, $dryRun),
            ];
        }

        // Start elements passed without their stop element
        foreach (array_reverse($open) as ['type' => $type, 'id' => $id]) {
            $previous = $id ?? $this->writer->create('tl_content', ['pid' => $pid, 'ptable' => $ptable], ['type' => $type], $context, $dryRun, ['after' => (int) $previous])->id;
            $created[] = ['id' => $previous, 'type' => $type, 'children' => []];
        }

        if ($hasWrappers && null === $problem && null !== $problem = $this->columns?->problem($ptable, $pid)) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The columns would be broken: %s.', $problem), 'Every start element needs exactly one stop element, columns inside a column set. columns_create adds them for you.');
        }

        return $created;
    }

    /**
     * @param list<array<string, mixed>> $tree
     */
    private static function created(array $tree): int
    {
        return array_sum(array_map(static fn (array $element): int => 1 + self::created($element['children']), $tree));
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
