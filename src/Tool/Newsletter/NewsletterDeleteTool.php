<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Newsletter;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class NewsletterDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'newsletter_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a newsletter. It is stored in the back end undo list ("Restore"). Run with dry_run first.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsletterEntities::newsletter();
    }
}
