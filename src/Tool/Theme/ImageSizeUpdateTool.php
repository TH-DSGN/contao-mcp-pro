<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class ImageSizeUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'image_size_update';
    }

    public function getDescription(): string
    {
        return 'Changes settings of an image size (tl_image_size). Only the passed fields change; each save creates a version. Read the current values with image_size_get.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::imageSize();
    }
}
