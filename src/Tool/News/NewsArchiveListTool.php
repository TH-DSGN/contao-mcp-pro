<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\News;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class NewsArchiveListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'news_archive_list';
    }

    public function getDescription(): string
    {
        return 'Lists the news archives (tl_news_archive) the user may edit, with their number of news items and the news reader page. Next: news_list with archive_id.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsEntities::archive();
    }
}
