<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Newsletter;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class NewsletterChannelUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'newsletter_channel_update';
    }

    public function getDescription(): string
    {
        return 'Changes a newsletter channel (tl_newsletter_channel), e.g. title, sender or reader page. Only the passed fields change; each save creates a version.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsletterEntities::channel();
    }
}
