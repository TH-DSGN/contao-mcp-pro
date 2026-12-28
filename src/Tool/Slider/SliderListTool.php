<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Slider;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class SliderListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'slider_list';
    }

    public function getDescription(): string
    {
        return 'Lists the sliders (tl_rocksolid_slider, RockSolid Slider) with their type and number of slides. A slider appears on the website through a content element of type "rocksolid_slider" with its ID in "rsts_id".';
    }

    protected function createDefinition(): EntityDefinition
    {
        return SliderEntities::slider();
    }
}
