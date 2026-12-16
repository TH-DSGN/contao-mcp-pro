<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Faq;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityFilter;

/**
 * FAQ categories (tl_faq_category) and questions (tl_faq) of contao/faq-bundle.
 */
final class FaqEntities
{
    public const BUNDLE = 'ContaoFaqBundle';

    public const PACKAGE = 'contao/faq-bundle';

    public static function category(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_faq_category',
            label: 'FAQ category',
            module: 'faq',
            listTool: 'faq_category_list',
            getTool: 'faq_category_get',
            listColumns: ['title' => 'title', 'headline' => 'headline', 'jump_to' => 'jumpTo'],
            searchColumns: ['title', 'headline'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            orderBy: [['title', 'ASC']],
            fieldSchema: [
                'title' => ['type' => 'string', 'description' => 'Category title (required).'],
                'headline' => ['type' => 'string', 'description' => 'Headline shown above the questions (required).'],
                'jumpTo' => ['type' => 'integer', 'description' => 'ID of the page that shows a single answer (FAQ reader).'],
            ],
            counts: ['faq_count' => ['table' => 'tl_faq']],
            plural: 'FAQ categories',
        );
    }

    public static function faq(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_faq',
            label: 'FAQ',
            module: 'faq',
            listTool: 'faq_list',
            getTool: 'faq_get',
            listColumns: ['question' => 'question', 'alias' => 'alias', 'published' => 'published'],
            searchColumns: ['question', 'alias', 'answer'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            parentTable: 'tl_faq_category',
            parentArgument: 'category_id',
            parentLabel: 'FAQ category',
            parentListTool: 'faq_category_list',
            filters: ['published' => EntityFilter::boolean('published')],
            orderBy: [['pid', 'ASC'], ['sorting', 'ASC']],
            fieldSchema: [
                'question' => ['type' => 'string', 'description' => 'Question (required).'],
                'alias' => ['type' => 'string', 'description' => 'Generated from the question if empty.'],
                'answer' => ['type' => 'string', 'description' => 'Answer as HTML (required).'],
                'addImage' => ['type' => 'boolean'],
                'singleSRC' => ['type' => 'string', 'description' => 'Image as UUID or path (needs addImage).'],
                'pageTitle' => ['type' => 'string'],
                'description' => ['type' => 'string', 'description' => 'Meta description.'],
                'published' => ['type' => 'boolean'],
            ],
            sortable: true,
        );
    }
}
