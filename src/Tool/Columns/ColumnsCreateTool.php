<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Columns;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Content\ContentCreateTreeTool;
use ThDsgn\ContaoMcpBundle\Tool\Content\ContentFields;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ExtensionToolInterface;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Creates a complete column set, so that nobody has to place start and stop
 * elements by hand.
 */
final class ColumnsCreateTool implements ExtensionToolInterface
{
    private const MAX_COLUMNS = 24;

    private const LAYOUT = '/^[1-9]\d?(-[1-9]\d?){0,5}$/';

    public function __construct(
        private readonly ContentCreateTreeTool $tree,
        private readonly Extensions $extensions,
    ) {
    }

    public function getName(): string
    {
        return 'columns_create';
    }

    public function getDescription(): string
    {
        return 'Creates a multi-column area (RockSolid Columns) with its content in one step, all or nothing. Each entry of "columns" is one column with its elements; the start and stop elements are added for you. More columns than the layout has wrap into the next row. Add elements to a column later with content_create and the position {"after": <element in that column>}. Run with dry_run first; check the result with page_preview.';
    }

    public function getInputSchema(): array
    {
        $layout = static fn (string $description): array => ['type' => 'string', 'pattern' => trim(self::LAYOUT, '/'), 'description' => $description];

        return [
            'type' => 'object',
            'properties' => [
                'parent_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'ID of the parent (article, news item, event, element, node or slide).'],
                'parent_table' => ContentFields::PARENT_TABLE,
                'position' => WriteSchema::position('elements of the parent'),
                'large' => $layout('Desktop layout: the number of equal columns ("3") or their proportions ("1-2" = one third and two thirds). Max. 6 columns per row. Default: as many as passed.'),
                'medium' => $layout('Tablet layout, same format. Default: like large.'),
                'small' => $layout('Phone layout, same format. Default: "1" (columns below each other).'),
                'columns' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'maxItems' => self::MAX_COLUMNS,
                    'items' => [
                        'type' => 'object',
                        'properties' => ['elements' => ['type' => 'array', 'items' => ['$ref' => '#/$defs/element'], 'description' => 'The content elements of this column, in order; may be empty.']],
                        'required' => ['elements'],
                        'additionalProperties' => false,
                    ],
                ],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['parent_id', 'columns'],
            'additionalProperties' => false,
            '$defs' => $this->tree->getInputSchema()['$defs'],
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Create columns', readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function getRequiredExtension(): array
    {
        return ['bundle' => ColumnWrappers::BUNDLE, 'package' => ColumnWrappers::PACKAGE];
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->extensions->require(ColumnWrappers::BUNDLE, ColumnWrappers::PACKAGE);

        $columns = $arguments['columns'] ?? null;

        if (!\is_array($columns) || [] === $columns || !array_is_list($columns) || \count($columns) > self::MAX_COLUMNS) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Pass 1 to %d columns as a list in "columns".', self::MAX_COLUMNS), 'Example: [{"elements": [{"fields": {"type": "text", "text": "<p>…</p>"}}]}].');
        }

        $fields = ['type' => 'rs_columns_start'];
        $defaults = ['large' => (string) min(6, \count($columns)), 'small' => '1'];

        foreach (['large', 'medium', 'small'] as $size) {
            $layout = $arguments[$size] ?? $defaults[$size] ?? null;

            if (null === $layout) {
                continue;
            }

            if (!\is_string($layout) || 1 !== preg_match(self::LAYOUT, $layout) || (!str_contains($layout, '-') && (int) $layout > 6)) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Invalid layout for "%s".', $size), 'Use the number of equal columns ("3", max. 6) or proportions ("1-2-1").');
            }

            $fields['rs_columns_'.$size] = $layout;
        }

        $elements = [['fields' => $fields, 'path' => 'columns']];

        foreach ($columns as $i => $column) {
            $children = \is_array($column) ? $column['elements'] ?? null : null;

            if (!\is_array($children) || !array_is_list($children)) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('columns[%d] needs a list "elements".', $i));
            }

            $elements[] = ['fields' => ['type' => 'rs_column_start'], 'path' => \sprintf('columns[%d]', $i)];

            foreach ($children as $k => $child) {
                $elements[] = \is_array($child) ? [...$child, 'path' => \sprintf('columns[%d].elements[%d]', $i, $k)] : $child;
            }

            $elements[] = ['fields' => ['type' => 'rs_column_stop'], 'path' => \sprintf('columns[%d]', $i)];
        }

        $elements[] = ['fields' => ['type' => 'rs_columns_stop'], 'path' => 'columns'];

        return $this->tree->execute([...array_intersect_key($arguments, array_flip(['parent_id', 'parent_table', 'position', 'dry_run'])), 'elements' => $elements], $context);
    }
}
