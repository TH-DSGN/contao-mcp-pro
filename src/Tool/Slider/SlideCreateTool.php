<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Slider;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

final class SlideCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'slide_create';
    }

    public function getDescription(): string
    {
        return 'Adds a slide to a slider of type "content". Slides are unpublished unless "published" is true. A slide of type "content" is filled with content_create or content_create_tree (parent_table tl_rocksolid_slide).';
    }

    protected function fetchParent(int $id): array
    {
        $slider = parent::fetchParent($id);

        if ('content' !== $slider['type']) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Slider %d shows only its own pictures, slides would never appear.', $id), 'Add pictures with slider_update in "multiSRC", or create a slider of type "content".');
        }

        return $slider;
    }

    protected function createDefinition(): EntityDefinition
    {
        return SliderEntities::slide();
    }
}
