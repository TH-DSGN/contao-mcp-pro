<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\News;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class NewsUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'news_update';
    }

    public function getDescription(): string
    {
        return 'Changes fields of a news item (tl_news), e.g. headline, teaser, date or "published". Only the passed fields change; each save creates a version. Read the current values with news_get.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsEntities::news();
    }
}
