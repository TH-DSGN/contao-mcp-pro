<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Faq;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class FaqCategoryCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'faq_category_create';
    }

    public function getDescription(): string
    {
        return 'Creates an FAQ category (tl_faq_category) with title and headline. Then add questions with faq_create.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FaqEntities::category();
    }
}
