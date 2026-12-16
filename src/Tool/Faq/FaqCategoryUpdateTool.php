<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Faq;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class FaqCategoryUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'faq_category_update';
    }

    public function getDescription(): string
    {
        return 'Changes settings of an FAQ category (tl_faq_category). Only the passed fields change. Read the current values with faq_category_get.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FaqEntities::category();
    }
}
