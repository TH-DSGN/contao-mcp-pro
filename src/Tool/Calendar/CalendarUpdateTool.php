<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Calendar;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class CalendarUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'calendar_update';
    }

    public function getDescription(): string
    {
        return 'Changes settings of a calendar (tl_calendar), e.g. title, reader page or protection. Only the passed fields change. Read the current values with calendar_get.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return CalendarEntities::calendar();
    }
}
