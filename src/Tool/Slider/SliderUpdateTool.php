<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Slider;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class SliderUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'slider_update';
    }

    public function getDescription(): string
    {
        return 'Changes a slider, e.g. its name or the pictures of an image slider ("multiSRC" replaces the whole list, in slide order). Each save creates a version.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return SliderEntities::slider();
    }
}
