<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Newsletter;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class NewsletterRecipientGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'newsletter_recipient_get';
    }

    public function getDescription(): string
    {
        return 'Returns one newsletter recipient (tl_newsletter_recipients). Find the ID with newsletter_recipient_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsletterEntities::recipient();
    }
}
