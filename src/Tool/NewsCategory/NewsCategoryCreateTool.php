<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\NewsCategory;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Entity\AbstractEntityTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class NewsCategoryCreateTool extends AbstractEntityTool
{
    public function getName(): string
    {
        return 'news_category_create';
    }

    public function getDescription(): string
    {
        return 'Creates a news category (tl_news_category), at the top level or below parent_id. Required: title. New categories are unpublished unless "published" is true. Check news_category_list first to avoid duplicates.';
    }

    public function getInputSchema(): array
    {
        $definition = $this->definition();

        return [
            'type' => 'object',
            'properties' => [
                'parent_id' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Parent category; 0 for the top level.'],
                'position' => WriteSchema::position('categories'),
                'fields' => WriteSchema::fields($definition->table, $definition->getTool, $definition->fieldSchema),
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['fields'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return $this->annotations('Create news category', false, false, false);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $parentId = (int) ($arguments['parent_id'] ?? 0);

        if ($parentId > 0) {
            $this->fetchReadable($parentId);
        }

        return WriteSchema::response($this->services->writer->create(NewsCategoryEntities::TABLE, ['pid' => $parentId], WriteSchema::fieldsArgument($arguments), $context, (bool) ($arguments['dry_run'] ?? false), WriteSchema::positionArgument($arguments)));
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsCategoryEntities::category();
    }

    protected function isVisible(array $row): bool
    {
        return !NewsCategoryEntities::isTranslation($row);
    }
}
