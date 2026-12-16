<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class ImageSizeItemUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'image_size_item_update';
    }

    public function getDescription(): string
    {
        return 'Changes a breakpoint of an image size (tl_image_size_item). Only the passed fields change; each save creates a version.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::imageSizeItem();
    }
}
