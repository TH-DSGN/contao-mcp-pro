<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Newsletter;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class NewsletterRecipientCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'newsletter_recipient_create';
    }

    public function getDescription(): string
    {
        return 'Adds a recipient to a newsletter channel (tl_newsletter_recipients). No confirmation e-mail is sent; only add and activate people who agreed to receive the newsletter.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsletterEntities::recipient();
    }
}
