<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\News;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityFilter;

/**
 * News archives (tl_news_archive) and news items (tl_news) of contao/news-bundle.
 */
final class NewsEntities
{
    public const BUNDLE = 'ContaoNewsBundle';

    public const PACKAGE = 'contao/news-bundle';

    public static function archive(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_news_archive',
            label: 'news archive',
            module: 'news',
            listTool: 'news_archive_list',
            getTool: 'news_archive_get',
            listColumns: ['title' => 'title', 'jump_to' => 'jumpTo', 'protected' => 'protected'],
            searchColumns: ['title'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            filters: ['protected' => EntityFilter::boolean('protected', 'Only archives restricted to member groups.')],
            orderBy: [['title', 'ASC']],
            fieldSchema: [
                'title' => ['type' => 'string', 'description' => 'Archive title (required).'],
                'jumpTo' => ['type' => 'integer', 'description' => 'ID of the page that shows the full news item (news reader).'],
                'protected' => ['type' => 'boolean', 'description' => 'Restrict the archive to member groups ("groups").'],
                'groups' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Member group IDs, if "protected".'],
            ],
            counts: ['news_count' => ['table' => 'tl_news']],
        );
    }

    public static function news(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_news',
            label: 'news item',
            module: 'news',
            listTool: 'news_list',
            getTool: 'news_get',
            listColumns: [
                'headline' => 'headline',
                'alias' => 'alias',
                'date' => 'date',
                'time' => 'time',
                'featured' => 'featured',
                'published' => 'published',
            ],
            searchColumns: ['headline', 'alias', 'subheadline', 'teaser'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            parentTable: 'tl_news_archive',
            parentArgument: 'archive_id',
            parentLabel: 'news archive',
            parentListTool: 'news_archive_list',
            filters: [
                'published' => EntityFilter::boolean('published'),
                'featured' => EntityFilter::boolean('featured'),
            ],
            orderBy: [['date', 'DESC'], ['id', 'DESC']],
            fieldSchema: [
                'headline' => ['type' => 'string', 'description' => 'Headline (required).'],
                'alias' => ['type' => 'string', 'description' => 'Generated from the headline if empty.'],
                'date' => ['type' => 'string', 'format' => 'date', 'description' => 'Date, e.g. "2026-12-31" (default: today).'],
                'time' => ['type' => 'string', 'description' => 'Time, e.g. "09:30" (default: now).'],
                'subheadline' => ['type' => 'string'],
                'teaser' => ['type' => 'string', 'description' => 'Teaser text (HTML). The full text goes into content elements (content_create with parent_table "tl_news").'],
                'addImage' => ['type' => 'boolean'],
                'singleSRC' => ['type' => 'string', 'description' => 'Image as UUID or path (needs addImage).'],
                'source' => ['type' => 'string', 'enum' => ['default', 'internal', 'article', 'external'], 'description' => 'Where the news item links to; "default" shows the news reader.'],
                'url' => ['type' => 'string', 'description' => 'Target URL if source is "external".'],
                'pageTitle' => ['type' => 'string'],
                'description' => ['type' => 'string', 'description' => 'Meta description.'],
                'featured' => ['type' => 'boolean'],
                'published' => ['type' => 'boolean'],
            ],
            counts: ['content_count' => ['table' => 'tl_content', 'ptable' => 'tl_news']],
            plural: 'news items',
        );
    }
}
