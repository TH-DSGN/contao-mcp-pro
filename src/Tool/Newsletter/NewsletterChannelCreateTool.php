<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Newsletter;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class NewsletterChannelCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'newsletter_channel_create';
    }

    public function getDescription(): string
    {
        return 'Creates a newsletter channel (tl_newsletter_channel) with title and sender. Then add newsletters with newsletter_create and recipients with newsletter_recipient_create.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsletterEntities::channel();
    }
}
