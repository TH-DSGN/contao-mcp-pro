<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Newsletter;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class NewsletterUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'newsletter_update';
    }

    public function getDescription(): string
    {
        return 'Changes a newsletter (tl_newsletter), e.g. subject, preheader or content. Only the passed fields change; each save creates a version. Nothing is sent; sending is only possible manually in the back end.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsletterEntities::newsletter();
    }
}
