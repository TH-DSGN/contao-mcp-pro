<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class ModuleDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'module_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a front end module (stored in the back end undo list). Refused with blocked_by_usage while a layout, content element or insert tag uses it; then name these usages to the user and ask. Run with dry_run first.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::module();
    }
}
