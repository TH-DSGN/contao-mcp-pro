<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Newsletter;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class NewsletterChannelGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'newsletter_channel_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one newsletter channel (tl_newsletter_channel), e.g. sender and newsletter reader page. Find the ID with newsletter_channel_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsletterEntities::channel();
    }
}
