<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Slider;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class SlideListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'slide_list';
    }

    public function getDescription(): string
    {
        return 'Lists slides (tl_rocksolid_slide) in display order, optionally of one slider, with type, publication state and number of content elements. Only sliders of type "content" have slides.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return SliderEntities::slide();
    }
}
