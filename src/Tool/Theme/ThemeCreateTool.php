<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class ThemeCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'theme_create';
    }

    public function getDescription(): string
    {
        return 'Creates a theme (tl_theme) with name and author. Then add page layouts (layout_create), front end modules (module_create) and image sizes (image_size_create) to it.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::theme();
    }
}
