<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class ThemeListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'theme_list';
    }

    public function getDescription(): string
    {
        return 'Lists the themes (tl_theme) with their number of page layouts, front end modules and image sizes. Needs the back end module "Themes". Next: layout_list, module_list or image_size_list with theme_id.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::theme();
    }
}
