<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\News;

use Doctrine\DBAL\Query\QueryBuilder;
use ThDsgn\ContaoMcpBundle\Tool\Entity\DateArgument;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;
use ThDsgn\ContaoMcpBundle\Tool\NewsCategory\NewsCategoryEntities;

final class NewsListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'news_list';
    }

    public function getDescription(): string
    {
        return 'Lists news items (tl_news) the user may edit, newest first, optionally of one archive and within a date range (from/to). Use news_get for details and content_list (parent_table tl_news) for the text.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsEntities::news();
    }

    protected function extraProperties(): array
    {
        $properties = DateArgument::rangeProperties('news items dated');

        if ($this->services->extensions->has(NewsCategoryEntities::BUNDLE)) {
            $properties['category_id'] = ['type' => 'integer', 'minimum' => 1, 'description' => 'Only news items with this category (news_category_list).'];
        }

        return $properties;
    }

    protected function applyExtra(QueryBuilder $qb, array $arguments): void
    {
        if (isset($arguments['from'])) {
            $qb->andWhere('date >= :from')->setParameter('from', DateArgument::timestamp($arguments['from'], false));
        }

        if (isset($arguments['category_id'])) {
            $this->services->extensions->require(NewsCategoryEntities::BUNDLE, NewsCategoryEntities::PACKAGE);

            $qb->andWhere('id IN (SELECT news_id FROM tl_news_categories WHERE category_id = :category)')->setParameter('category', (int) $arguments['category_id']);
        }

        if (isset($arguments['to'])) {
            $qb->andWhere('date <= :to')->setParameter('to', DateArgument::timestamp($arguments['to'], true));
        }
    }
}
