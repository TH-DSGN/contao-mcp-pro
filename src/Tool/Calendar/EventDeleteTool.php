<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Calendar;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class EventDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'event_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes an event with its content elements. Everything is stored in the back end undo list ("Restore"). Run with dry_run first to see what would be deleted.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return CalendarEntities::event();
    }
}
