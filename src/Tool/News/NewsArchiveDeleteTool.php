<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\News;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class NewsArchiveDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'news_archive_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a news archive with all its news items and their content elements. Everything is stored in the back end undo list ("Restore"). Run with dry_run first to see what would be deleted.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsEntities::archive();
    }
}
