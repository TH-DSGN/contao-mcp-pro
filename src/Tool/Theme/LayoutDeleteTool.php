<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class LayoutDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'layout_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a page layout (stored in the back end undo list). Refused with blocked_by_usage while pages use the layout; then name these pages to the user and ask. Run with dry_run first.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::layout();
    }
}
