<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class ThemeUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'theme_update';
    }

    public function getDescription(): string
    {
        return 'Changes settings of a theme (tl_theme), e.g. name, author or template folder. Only the passed fields change; each save creates a version. Read the current values with theme_get.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::theme();
    }
}
