<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class ModuleListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'module_list';
    }

    public function getDescription(): string
    {
        return 'Lists the front end modules (tl_module), optionally of one theme (theme_id) or one type (filters.type), e.g. navigations, custom HTML, search or news lists. Needs the theme permission "Front end modules". Next: module_get; usage_find shows where a module is placed.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::module();
    }
}
