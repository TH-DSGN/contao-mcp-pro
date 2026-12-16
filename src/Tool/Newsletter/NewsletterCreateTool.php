<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Newsletter;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class NewsletterCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'newsletter_create';
    }

    public function getDescription(): string
    {
        return 'Creates a newsletter draft (tl_newsletter) in a channel. Nothing is sent: sending is only possible manually in the Contao back end.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsletterEntities::newsletter();
    }
}
