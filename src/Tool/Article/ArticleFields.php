<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Article;

/**
 * The most used article fields for the input schemas.
 */
final class ArticleFields
{
    public const SCHEMA = [
        'title' => ['type' => 'string', 'description' => 'Article title (required for new articles).'],
        'alias' => ['type' => 'string', 'description' => 'Generated from the title if empty.'],
        'inColumn' => ['type' => 'string', 'description' => 'Layout column, e.g. "main" (default for new articles), "left", "right", "header", "footer".'],
        'published' => ['type' => 'boolean'],
        'teaser' => ['type' => 'string', 'description' => 'Teaser text (HTML).'],
    ];
}
