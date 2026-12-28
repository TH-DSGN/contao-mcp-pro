<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Slider;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class SliderGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'slider_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one slider, for image sliders with the pictures in order. The slides of a content slider: slide_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return SliderEntities::slider();
    }
}
