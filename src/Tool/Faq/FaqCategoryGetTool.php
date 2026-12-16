<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Faq;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class FaqCategoryGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'faq_category_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one FAQ category (tl_faq_category). Find the ID with faq_category_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FaqEntities::category();
    }
}
