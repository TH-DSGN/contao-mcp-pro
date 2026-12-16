<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Faq;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class FaqListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'faq_list';
    }

    public function getDescription(): string
    {
        return 'Lists questions (tl_faq) the user may edit in back end order, optionally of one category. Use faq_get for the answer.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FaqEntities::faq();
    }
}
