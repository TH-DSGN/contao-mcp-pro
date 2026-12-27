<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\NewsCategory;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class NewsCategoryGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'news_category_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one news category (tl_news_category) with Contao field names. Find the ID with news_category_list.';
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
