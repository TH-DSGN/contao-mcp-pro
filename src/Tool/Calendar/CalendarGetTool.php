<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Calendar;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class CalendarGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'calendar_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one calendar (tl_calendar). Find the ID with calendar_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return CalendarEntities::calendar();
    }
}
