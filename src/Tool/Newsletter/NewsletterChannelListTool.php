<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Newsletter;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class NewsletterChannelListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'newsletter_channel_list';
    }

    public function getDescription(): string
    {
        return 'Lists the newsletter channels (tl_newsletter_channel) the user may edit, with their number of newsletters and recipients. Next: newsletter_list or newsletter_recipient_list with channel_id.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsletterEntities::channel();
    }
}
