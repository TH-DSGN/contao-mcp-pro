<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class ImageSizeCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'image_size_create';
    }

    public function getDescription(): string
    {
        return 'Creates an image size (tl_image_size) in a theme: width, height, resize mode, densities, sizes, formats, lazy loading. Add responsive breakpoints with image_size_item_create.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::imageSize();
    }
}
