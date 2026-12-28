<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Slider;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class SlideUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'slide_update';
    }

    public function getDescription(): string
    {
        return 'Changes a slide, e.g. title, image, link or published. Change the order with slide_move. Each save creates a version.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return SliderEntities::slide();
    }
}
