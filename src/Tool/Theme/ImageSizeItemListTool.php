<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class ImageSizeItemListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'image_size_item_list';
    }

    public function getDescription(): string
    {
        return 'Lists the responsive breakpoints (tl_image_size_item) of an image size in their order: media query, dimensions, densities. Find the image size with image_size_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::imageSizeItem();
    }
}
