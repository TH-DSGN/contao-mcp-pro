<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\News;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class NewsGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'news_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one news item (tl_news) with Contao\'s field names, plus its archive and the number of content elements. Find the ID with news_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsEntities::news();
    }
}
