<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class ImageSizeGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'image_size_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one image size (tl_image_size). Its responsive breakpoints are listed with image_size_item_list. Find the ID with image_size_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::imageSize();
    }
}
