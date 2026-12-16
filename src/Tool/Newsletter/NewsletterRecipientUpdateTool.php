<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Newsletter;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class NewsletterRecipientUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'newsletter_recipient_update';
    }

    public function getDescription(): string
    {
        return 'Changes a newsletter recipient (tl_newsletter_recipients), e.g. the e-mail address or the active state (deactivate instead of deleting to keep the history).';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsletterEntities::recipient();
    }
}
