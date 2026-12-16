<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Faq;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class FaqDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'faq_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a question. It is stored in the back end undo list ("Restore"). Run with dry_run first to check it.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FaqEntities::faq();
    }
}
