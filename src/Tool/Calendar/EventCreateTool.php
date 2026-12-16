<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Calendar;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class EventCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'event_create';
    }

    public function getDescription(): string
    {
        return 'Creates an event in a calendar (tl_calendar_events). Required: title and startDate; add addTime with startTime/endTime for timed events. New events are unpublished unless "published" is true. Write the description as content elements with content_create (parent_table tl_calendar_events) or put a short text into teaser.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return CalendarEntities::event();
    }
}
