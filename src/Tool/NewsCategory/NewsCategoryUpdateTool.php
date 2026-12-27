<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\NewsCategory;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class NewsCategoryUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'news_category_update';
    }

    public function getDescription(): string
    {
        return 'Changes settings of a news category (tl_news_category), e.g. title, alias or published. Move it with news_category_move. Each save creates a version.';
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();
        $this->fetchReadable((int) ($arguments['id'] ?? 0));

        return parent::execute($arguments, $context);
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
