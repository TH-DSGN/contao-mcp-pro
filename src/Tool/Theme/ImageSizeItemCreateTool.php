<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class ImageSizeItemCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'image_size_item_create';
    }

    public function getDescription(): string
    {
        return 'Adds a responsive breakpoint (tl_image_size_item) to an image size: a media query, e.g. "(max-width: 600px)", with its own width, height, resize mode and densities. Use position to place it before or after another breakpoint.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::imageSizeItem();
    }
}
