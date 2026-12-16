<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Page;

/**
 * The most used page fields for the input schemas, and the defaults of a new page.
 */
final class PageFields
{
    public const SCHEMA = [
        'title' => ['type' => 'string', 'description' => 'Page name (required for new pages).'],
        'type' => ['type' => 'string', 'description' => 'Page type, e.g. "regular" (default), "forward", "redirect", "root", "error_404".'],
        'alias' => ['type' => 'string', 'description' => 'URL alias; generated from the title if empty.'],
        'pageTitle' => ['type' => 'string', 'description' => 'Title tag (SEO).'],
        'description' => ['type' => 'string', 'description' => 'Meta description.'],
        'published' => ['type' => 'boolean'],
        'hide' => ['type' => 'boolean', 'description' => 'Hide in the navigation.'],
        'jumpTo' => ['type' => 'integer', 'description' => 'Target page of a forward page.'],
    ];

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    public static function withDefaults(array $fields, int $parentId): array
    {
        if (!isset($fields['type'])) {
            $fields['type'] = 0 === $parentId ? 'root' : 'regular';
        }

        return $fields;
    }
}
