<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class LayoutListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'layout_list';
    }

    public function getDescription(): string
    {
        return 'Lists the page layouts (tl_layout), optionally of one theme (theme_id), with rows, columns and page template. Needs the theme permission "Page layouts". Next: layout_get for the modules per section; pages pick a layout with page_update (includeLayout, layout).';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::layout();
    }
}
