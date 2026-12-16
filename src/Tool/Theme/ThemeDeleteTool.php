<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class ThemeDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'theme_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a theme with ALL its page layouts, front end modules and image sizes (stored in the back end undo list). Refused with blocked_by_usage while pages use one of its layouts or content elements use its modules or image sizes; then name these usages to the user and ask. Run with dry_run first.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::theme();
    }
}
