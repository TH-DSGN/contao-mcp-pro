<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\NewsCategory;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityFilter;

/**
 * News categories of codefog/contao-news_categories, a tree of tl_news_category.
 * With terminal42/dc_multilingual, their translations are rows of the same table
 * (column "lid"); the tools only handle the main records.
 */
final class NewsCategoryEntities
{
    public const BUNDLE = 'CodefogNewsCategoriesBundle';

    public const PACKAGE = 'codefog/contao-news_categories';

    public const TABLE = 'tl_news_category';

    public static function category(): EntityDefinition
    {
        return new EntityDefinition(
            table: self::TABLE,
            label: 'news category',
            module: 'news',
            listTool: 'news_category_list',
            getTool: 'news_category_get',
            listColumns: ['parent_id' => 'pid', 'title' => 'title', 'frontend_title' => 'frontendTitle', 'alias' => 'alias', 'published' => 'published'],
            searchColumns: ['title', 'frontendTitle', 'alias'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            filters: [
                'published' => EntityFilter::boolean('published'),
                'parent_id' => EntityFilter::equals('pid', ['type' => 'integer', 'minimum' => 0, 'description' => 'Only direct subcategories of this category; 0 for the top level.']),
            ],
            orderBy: [['pid', 'ASC'], ['sorting', 'ASC'], ['id', 'ASC']],
            fieldSchema: [
                'title' => ['type' => 'string', 'description' => 'Title in the back end (required).'],
                'frontendTitle' => ['type' => 'string', 'description' => 'Title on the website, if different.'],
                'alias' => ['type' => 'string', 'description' => 'Generated from the title if empty.'],
                'description' => ['type' => 'string', 'description' => 'Description (HTML).'],
                'image' => ['type' => 'string', 'description' => 'Image as UUID or path.'],
                'jumpTo' => ['type' => 'integer', 'description' => 'ID of a page that lists the news of this category.'],
                'published' => ['type' => 'boolean', 'description' => 'Unpublished categories are not shown on the website.'],
            ],
            plural: 'news categories',
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function isTranslation(array $row): bool
    {
        return (int) ($row['lid'] ?? 0) > 0;
    }
}
