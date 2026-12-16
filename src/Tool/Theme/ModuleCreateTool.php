<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class ModuleCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'module_create';
    }

    public function getDescription(): string
    {
        return 'Creates a front end module (tl_module) in a theme, e.g. type navigation, customnav, html or search. Then place it in a layout (layout_update, modules), in a content element (content_create type module) or by insert tag {{insert_module::ID}}.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::module();
    }
}
