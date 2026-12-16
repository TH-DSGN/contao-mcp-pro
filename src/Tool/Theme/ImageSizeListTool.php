<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class ImageSizeListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'image_size_list';
    }

    public function getDescription(): string
    {
        return 'Lists the image sizes (tl_image_size), optionally of one theme (theme_id), with dimensions, resize mode, densities and number of breakpoints. Needs the theme permission "Image sizes". Content elements and modules select an image size by its ID in "size"/"imgSize" ([ "", "", "<ID>" ]).';
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::imageSize();
    }
}
