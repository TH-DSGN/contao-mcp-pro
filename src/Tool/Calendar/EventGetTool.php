<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Calendar;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class EventGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'event_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one event (tl_calendar_events) with Contao\'s field names, plus its calendar and the number of content elements. Find the ID with event_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return CalendarEntities::event();
    }
}
