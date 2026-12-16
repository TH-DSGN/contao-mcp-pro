<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Calendar;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class CalendarCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'calendar_create';
    }

    public function getDescription(): string
    {
        return 'Creates a calendar (tl_calendar). Set jumpTo to the page with the event reader module so that events get URLs. Then add events with event_create.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return CalendarEntities::calendar();
    }
}
