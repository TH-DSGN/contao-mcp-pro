<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Calendar;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class CalendarListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'calendar_list';
    }

    public function getDescription(): string
    {
        return 'Lists the calendars (tl_calendar) the user may edit, with their number of events and the event reader page. Next: event_list with calendar_id.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return CalendarEntities::calendar();
    }
}
