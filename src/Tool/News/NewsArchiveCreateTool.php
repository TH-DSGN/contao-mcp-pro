<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\News;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class NewsArchiveCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'news_archive_create';
    }

    public function getDescription(): string
    {
        return 'Creates a news archive (tl_news_archive). Set jumpTo to the page with the news reader module so that news items get URLs. Then add news with news_create.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsEntities::archive();
    }
}
