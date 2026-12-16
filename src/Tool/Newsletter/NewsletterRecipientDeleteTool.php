<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Newsletter;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class NewsletterRecipientDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'newsletter_recipient_delete';
    }

    public function getDescription(): string
    {
        return 'Removes a recipient from a newsletter channel. Stored in the back end undo list ("Restore"). Run with dry_run first.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsletterEntities::recipient();
    }
}
