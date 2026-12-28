<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Slider;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class SliderCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'slider_create';
    }

    public function getDescription(): string
    {
        return 'Creates a slider. From pictures only: {"name": "…", "type": "image", "multiSRC": ["files/a.jpg", "files/b.jpg"]} (find files with files_search). With texts, links or videos: type "content", then add slides with slide_create. Afterwards show it with content_create: {"type": "rocksolid_slider", "rsts_id": <slider ID>}.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return SliderEntities::slider();
    }
}
