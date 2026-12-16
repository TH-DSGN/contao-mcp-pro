<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Faq;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class FaqCategoryDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'faq_category_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes an FAQ category with all its questions. Everything is stored in the back end undo list ("Restore"). Run with dry_run first to see what would be deleted.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FaqEntities::category();
    }
}
