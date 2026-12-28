<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Slider;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class SlideDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'slide_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a slide with its content elements into the back end undo list. To only hide it, use slide_update with "published": false.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return SliderEntities::slide();
    }
}
