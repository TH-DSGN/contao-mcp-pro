<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\NewsCategory;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Entity\AbstractEntityTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class NewsCategoryMoveTool extends AbstractEntityTool
{
    public function getName(): string
    {
        return 'news_category_move';
    }

    public function getDescription(): string
    {
        return 'Moves a news category (with its subcategories) below another category and/or to another position.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => $this->idProperty(),
                'parent_id' => ['type' => 'integer', 'minimum' => 0, 'description' => 'New parent category, 0 for the top level; omit to only change the position.'],
                'position' => WriteSchema::position('categories'),
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return $this->annotations('Move news category', false, false, false);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $row = $this->fetchReadable((int) ($arguments['id'] ?? 0));
        $core = [];

        if (isset($arguments['parent_id'])) {
            $core['pid'] = (int) $arguments['parent_id'];

            if ($core['pid'] > 0) {
                $this->fetchReadable($core['pid']);
            }
        }

        return WriteSchema::response($this->services->writer->move(NewsCategoryEntities::TABLE, (int) $row['id'], $core, $context, (bool) ($arguments['dry_run'] ?? false), WriteSchema::positionArgument($arguments)));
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
