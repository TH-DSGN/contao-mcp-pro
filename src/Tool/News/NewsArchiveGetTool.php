<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\News;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class NewsArchiveGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'news_archive_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one news archive (tl_news_archive). Find the ID with news_archive_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsEntities::archive();
    }
}
