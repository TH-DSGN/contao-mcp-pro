<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class ModuleUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'module_update';
    }

    public function getDescription(): string
    {
        return 'Changes settings of a front end module (tl_module). Only the passed fields change; each save creates a version. Read the current values with module_get.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::module();
    }
}
