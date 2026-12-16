<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Faq;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class FaqCategoryListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'faq_category_list';
    }

    public function getDescription(): string
    {
        return 'Lists the FAQ categories (tl_faq_category) the user may edit, with their number of questions. Next: faq_list with category_id.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FaqEntities::category();
    }
}
