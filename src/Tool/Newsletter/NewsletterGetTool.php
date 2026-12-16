<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Newsletter;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class NewsletterGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'newsletter_get';
    }

    public function getDescription(): string
    {
        return 'Returns one newsletter (tl_newsletter) with subject, HTML and text content and sender. Find the ID with newsletter_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NewsletterEntities::newsletter();
    }
}
