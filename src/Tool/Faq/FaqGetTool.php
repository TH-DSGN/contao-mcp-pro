<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Faq;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class FaqGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'faq_get';
    }

    public function getDescription(): string
    {
        return 'Returns one question (tl_faq) with its answer and settings, using Contao\'s field names, plus its category. Find the ID with faq_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FaqEntities::faq();
    }
}
