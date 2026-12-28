<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Slider;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class SlideGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'slide_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one slide. The content elements of a slide of type "content": content_list with ptable tl_rocksolid_slide.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return SliderEntities::slide();
    }
}
