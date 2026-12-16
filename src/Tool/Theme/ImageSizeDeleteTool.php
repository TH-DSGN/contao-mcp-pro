<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class ImageSizeDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'image_size_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes an image size with its breakpoints (stored in the back end undo list). Refused with blocked_by_usage while content elements, modules or layouts use it; then name these usages to the user and ask. Run with dry_run first.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::imageSize();
    }
}
