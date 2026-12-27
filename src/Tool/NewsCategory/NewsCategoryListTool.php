<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\NewsCategory;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class NewsCategoryListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'news_category_list';
    }

    public function getDescription(): string
    {
        return 'Lists the news categories (tl_news_category, codefog/contao-news_categories) with their parent category and number of news items. Assign them with news_create or news_update in the field "categories" (list of IDs); news_list filters by category_id.';
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $result = parent::execute($arguments, $context);

        foreach ($result['items'] as $i => $item) {
            $result['items'][$i]['news_count'] = (int) $this->services->connection->fetchOne('SELECT COUNT(*) FROM tl_news_categories WHERE category_id = ?', [$item['id']]);
        }

        return $result;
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
