<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\News;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class NewsCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'news_create';
    }

    public function getDescription(): string
    {
        return 'Creates a news item in an archive (tl_news). Required: headline; date and time default to now. New items are unpublished unless "published" is true. Write the text as content elements with content_create (parent_table tl_news) and a short summary into teaser.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsEntities::news();
    }
}
