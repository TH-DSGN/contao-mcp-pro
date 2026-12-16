<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class LayoutGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'layout_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one page layout (tl_layout): rows, columns, sections, the front end modules per section (modules), style sheets, scripts and expert settings. Find the ID with layout_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::layout();
    }
}
