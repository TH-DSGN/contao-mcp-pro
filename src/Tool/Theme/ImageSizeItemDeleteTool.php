<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class ImageSizeItemDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'image_size_item_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a breakpoint of an image size (stored in the back end undo list). Run with dry_run first.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::imageSizeItem();
    }
}
