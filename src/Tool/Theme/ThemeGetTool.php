<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class ThemeGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'theme_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one theme (tl_theme): name, author, folders, template folder. Find the ID with theme_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::theme();
    }
}
