<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Faq;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class FaqUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'faq_update';
    }

    public function getDescription(): string
    {
        return 'Changes fields of a question (tl_faq), e.g. question, answer or "published". Only the passed fields change; each save creates a version. Read the current values with faq_get.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FaqEntities::faq();
    }
}
