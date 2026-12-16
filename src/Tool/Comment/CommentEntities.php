<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Comment;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityFilter;

/**
 * Comments (tl_comments) of contao/comments-bundle on pages, news, events, FAQ
 * and content elements.
 */
final class CommentEntities
{
    public const BUNDLE = 'ContaoCommentsBundle';

    public const PACKAGE = 'contao/comments-bundle';

    public const SOURCES = ['tl_page', 'tl_content', 'tl_news', 'tl_calendar_events', 'tl_faq'];

    public static function comment(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_comments',
            label: 'comment',
            module: 'comments',
            listTool: 'comment_list',
            getTool: 'comment_get',
            listColumns: [
                'source' => 'source',
                'parent' => 'parent',
                'date' => 'date',
                'name' => 'name',
                'email' => 'email',
                'comment' => 'comment',
                'reply' => 'reply',
                'published' => 'published',
            ],
            searchColumns: ['name', 'email', 'comment'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            filters: [
                'source' => EntityFilter::equals('source', ['type' => 'string', 'enum' => self::SOURCES, 'description' => 'Table of the commented record, e.g. "tl_news".']),
                'parent' => EntityFilter::equals('parent', ['type' => 'integer', 'minimum' => 1, 'description' => 'ID of the commented record (use with source).']),
                'published' => EntityFilter::boolean('published', 'Published (true) or waiting for approval (false).'),
            ],
            orderBy: [['date', 'DESC'], ['id', 'DESC']],
            fieldSchema: [
                'published' => ['type' => 'boolean', 'description' => 'Approve (true) or hide (false) the comment.'],
                'addReply' => ['type' => 'boolean', 'description' => 'Add a reply (needs reply).'],
                'reply' => ['type' => 'string', 'description' => 'Reply text (HTML), shown below the comment.'],
                'comment' => ['type' => 'string', 'description' => 'Comment text, e.g. to remove personal data.'],
                'name' => ['type' => 'string'],
                'website' => ['type' => 'string'],
            ],
        );
    }
}
