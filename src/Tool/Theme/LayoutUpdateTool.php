<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class LayoutUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'layout_update';
    }

    public function getDescription(): string
    {
        return 'Changes settings of a page layout (tl_layout), e.g. columns, page template or the modules per section. "modules" replaces the whole list: read it with layout_get first. Each save creates a version.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::layout();
    }
}
