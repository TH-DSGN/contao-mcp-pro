<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\News;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class NewsArchiveUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'news_archive_update';
    }

    public function getDescription(): string
    {
        return 'Changes settings of a news archive (tl_news_archive), e.g. title, reader page or protection. Only the passed fields change. Read the current values with news_archive_get.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsEntities::archive();
    }
}
