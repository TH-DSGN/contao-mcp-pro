<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Newsletter;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class NewsletterListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'newsletter_list';
    }

    public function getDescription(): string
    {
        return 'Lists newsletters (tl_newsletter), usually of one channel (channel_id), newest first, with subject and whether and when they were sent. Use newsletter_get for the content.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsletterEntities::newsletter();
    }
}
