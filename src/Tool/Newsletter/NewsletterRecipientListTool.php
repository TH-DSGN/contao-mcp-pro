<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Newsletter;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class NewsletterRecipientListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'newsletter_recipient_list';
    }

    public function getDescription(): string
    {
        return 'Lists the recipients of newsletter channels (tl_newsletter_recipients), usually of one channel (channel_id), with e-mail, active state and subscription date. Search by e-mail with q.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsletterEntities::recipient();
    }
}
