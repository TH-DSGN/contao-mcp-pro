<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Newsletter;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class NewsletterChannelDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'newsletter_channel_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a newsletter channel with all its newsletters and recipients. Everything is stored in the back end undo list ("Restore"). Run with dry_run first to see what is affected.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsletterEntities::channel();
    }
}
