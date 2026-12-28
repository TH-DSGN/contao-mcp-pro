<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Slider;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class SliderDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'slider_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a slider with its slides and their content elements into the back end undo list. Refused with blocked_by_usage while a content element or module shows it. Try dry_run first.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return SliderEntities::slider();
    }
}
