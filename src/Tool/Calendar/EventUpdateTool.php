<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Calendar;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class EventUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'event_update';
    }

    public function getDescription(): string
    {
        return 'Changes fields of an event (tl_calendar_events), e.g. dates, times, location or "published". Only the passed fields change; each save creates a version. Read the current values with event_get.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return CalendarEntities::event();
    }
}
