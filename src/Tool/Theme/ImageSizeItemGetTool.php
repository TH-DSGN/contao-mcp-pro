<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class ImageSizeItemGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'image_size_item_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one image size breakpoint (tl_image_size_item). Find the ID with image_size_item_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::imageSizeItem();
    }
}
