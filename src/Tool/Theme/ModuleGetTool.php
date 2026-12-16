<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class ModuleGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'module_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one front end module (tl_module). Find the ID with module_list. Which fields apply depends on the type (the back end palette).';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::module();
    }
}
