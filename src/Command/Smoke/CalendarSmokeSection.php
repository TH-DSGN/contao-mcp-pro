<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\Calendar\CalendarEntities;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * Calendars and events: administrator, editor with one calendar, user without the
 * calendar module.
 */
final class CalendarSmokeSection implements SmokeSectionInterface
{
    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly McpSecurityContext $securityContext,
        private readonly Connection $connection,
        private readonly Extensions $extensions,
    ) {
    }

    public function getName(): string
    {
        return 'calendars and events';
    }

    public function run(SmokeRunner $runner): void
    {
        if (!$this->extensions->has(CalendarEntities::BUNDLE)) {
            $runner->assert('extension_not_available' === $this->error($runner->call('event_list')), 'event_list without the calendar bundle returns extension_not_available');

            return;
        }

        $f = $this->fixtures;

        try {
            $own = $f->insert('tl_calendar', ['tstamp' => time(), 'title' => 'MCP smoke own '.$f->suffix]);
            $foreign = $f->insert('tl_calendar', ['tstamp' => time(), 'title' => 'MCP smoke foreign '.$f->suffix]);
            $foreignEvent = $f->insert('tl_calendar_events', ['pid' => $foreign, 'tstamp' => time(), 'title' => 'Foreign event', 'alias' => 'mcp-smoke-foreign-'.$f->suffix, 'startDate' => strtotime('2030-01-10'), 'startTime' => strtotime('2030-01-10'), 'endTime' => strtotime('2030-01-10 23:59:59')]);

            $this->administrator($runner, $own);
            $this->editor($runner, $own, $foreign, $foreignEvent);
        } finally {
            foreach ($this->connection->fetchFirstColumn('SELECT id FROM tl_calendar WHERE title LIKE ?', ['MCP smoke%'.$f->suffix]) as $calendar) {
                $this->connection->executeStatement("DELETE FROM tl_version WHERE fromTable = 'tl_calendar_events' AND pid IN (SELECT id FROM tl_calendar_events WHERE pid = ?)", [(int) $calendar]);
                $this->connection->executeStatement("DELETE FROM tl_content WHERE ptable = 'tl_calendar_events' AND pid IN (SELECT id FROM tl_calendar_events WHERE pid = ?)", [(int) $calendar]);
                $this->connection->delete('tl_version', ['fromTable' => 'tl_calendar', 'pid' => (int) $calendar]);
                $this->connection->delete('tl_calendar_events', ['pid' => (int) $calendar]);
                $this->connection->delete('tl_calendar', ['id' => (int) $calendar]);
            }

            $f->cleanup();
        }
    }

    private function administrator(SmokeRunner $runner, int $own): void
    {
        $f = $this->fixtures;

        $calendar = $runner->call('calendar_create', ['fields' => ['title' => 'MCP smoke created '.$f->suffix]]);
        $runner->assert(!$calendar->isError && \is_int($calendar->data['id'] ?? null), 'calendar_create creates a calendar');

        $event = $runner->call('event_create', ['calendar_id' => $own, 'fields' => ['title' => 'Summer party', 'startDate' => '2030-07-03', 'addTime' => true, 'startTime' => '18:00', 'endTime' => '23:30', 'location' => 'Yard', 'published' => true]]);
        $eventId = (int) ($event->data['id'] ?? 0);
        $times = $this->connection->fetchAssociative('SELECT startTime, endTime FROM tl_calendar_events WHERE id = ?', [$eventId]);
        $runner->assert(!$event->isError && false !== $times && '2030-07-03 18:00' === date('Y-m-d H:i', (int) $times['startTime']) && '23:30' === date('H:i', (int) $times['endTime']), 'event_create stores date and times like the back end');

        $recurring = $runner->call('event_create', ['calendar_id' => $own, 'fields' => ['title' => 'Weekly meeting', 'startDate' => '2030-01-07', 'recurring' => true, 'repeatEach' => ['value' => 1, 'unit' => 'weeks'], 'recurrences' => 4]]);
        $repeatEnd = (int) $this->connection->fetchOne('SELECT repeatEnd FROM tl_calendar_events WHERE id = ?', [(int) ($recurring->data['id'] ?? 0)]);

        $runner->assert(!$recurring->isError && '2030-02-04' === date('Y-m-d', $repeatEnd), 'event_create calculates the end of recurring events');

        $runner->assert('validation_failed' === $this->error($runner->call('event_create', ['calendar_id' => $own, 'fields' => ['title' => 'No date']])), 'event_create without start date is rejected');

        $range = $runner->call('event_list', ['calendar_id' => $own, 'from' => '2030-01-20', 'to' => '2030-01-31']);
        $runner->assert(!$range->isError && ['Weekly meeting'] === array_column($range->data['items'] ?? [], 'title'), 'event_list finds recurring events within a date range');

        $search = $runner->call('event_list', ['q' => 'yard', 'filters' => ['published' => true], 'calendar_id' => $own]);
        $runner->assert(!$search->isError && [$eventId] === $runner->idsOf($search->data), 'event_list searches and filters');

        $get = $runner->call('event_get', ['id' => $eventId]);
        $runner->assert(!$get->isError && '2030-07-03' === ($get->data['startDate'] ?? null) && '18:00' === ($get->data['startTime'] ?? null), 'event_get shows dates and times like the back end form');

        $update = $runner->call('event_update', ['id' => $eventId, 'fields' => ['startTime' => '19:00']]);
        $runner->assert(!$update->isError && '2030-07-03 19:00' === date('Y-m-d H:i', (int) $this->connection->fetchOne('SELECT startTime FROM tl_calendar_events WHERE id = ?', [$eventId])), 'event_update moves the start time');

        $content = $runner->call('content_create', ['parent_id' => $eventId, 'parent_table' => 'tl_calendar_events', 'fields' => ['type' => 'text', 'text' => '<p>Program</p>']]);
        $runner->assert(!$content->isError && 1 === ($runner->call('event_get', ['id' => $eventId])->data['content_count'] ?? null), 'events take content elements');

        $dry = $runner->call('event_delete', ['id' => $eventId, 'dry_run' => true]);
        $runner->assert(!$dry->isError && 2 === ($dry->data['deleted_count'] ?? null) && false !== $this->connection->fetchOne('SELECT id FROM tl_calendar_events WHERE id = ?', [$eventId]), 'event_delete dry run lists the event with its content');

        $undo = (int) $this->connection->fetchOne('SELECT MAX(id) FROM tl_undo');
        $deleted = $runner->call('event_delete', ['id' => $eventId]);
        $runner->assert(!$deleted->isError && (int) $this->connection->fetchOne("SELECT COUNT(*) FROM tl_undo WHERE id > ? AND fromTable = 'tl_calendar_events'", [$undo]) > 0, 'event_delete stores the event in the undo list');
        $this->connection->executeStatement("DELETE FROM tl_undo WHERE id > ? AND fromTable = 'tl_calendar_events'", [$undo]);
    }

    private function editor(SmokeRunner $runner, int $own, int $foreign, int $foreignEvent): void
    {
        $f = $this->fixtures;
        $page = $f->page(0, 'root', 'Calendar editor root', ['dns' => 'mcp-calendar-'.$f->suffix.'.invalid', 'published' => 0]);

        $editor = $f->editor(
            'calendar',
            $page,
            ['calendar'],
            allowedFields: ['tl_calendar_events::title', 'tl_calendar_events::startDate', 'tl_calendar_events::location'],
            cud: ['tl_calendar_events::create', 'tl_calendar_events::update', 'tl_calendar_events::delete'],
            groupFields: ['calendars' => serialize([$own])],
        );

        $noCalendar = $f->editor('nocalendar', $page, ['page'], groupFields: ['calendars' => serialize([$own])]);

        $editorRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test'));
        $noCalendarRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($noCalendar, 'smoke_test'));

        $this->securityContext->runAs(
            $editor,
            function () use ($runner, $editorRunner, $own, $foreign, $foreignEvent): void {
                $calendars = $editorRunner->call('calendar_list', ['q' => 'MCP smoke']);
                $runner->assert(!$calendars->isError && [$own] === $runner->idsOf($calendars->data), 'calendar_list (editor) shows only the allowed calendars');

                $created = $editorRunner->call('event_create', ['calendar_id' => $own, 'fields' => ['title' => 'Editor event', 'startDate' => '2030-03-01', 'location' => 'Office']]);

                $runner->assert(!$created->isError, 'event_create (editor) works in an allowed calendar');

                $runner->assert('not_found' === $this->error($editorRunner->call('event_create', ['calendar_id' => $foreign, 'fields' => ['title' => 'x', 'startDate' => '2030-03-01']])), 'event_create (editor) in a foreign calendar returns not_found');
                $runner->assert('not_found' === $this->error($editorRunner->call('event_get', ['id' => $foreignEvent])), 'event_get (editor) of a foreign event returns not_found');
                $runner->assert('field_not_allowed' === $this->error($editorRunner->call('event_update', ['id' => (int) ($created->data['id'] ?? 0), 'fields' => ['pageTitle' => 'x']])), 'event_update (editor) of a field without permission returns field_not_allowed');
                $runner->assert('permission_denied' === $this->error($editorRunner->call('calendar_create', ['fields' => ['title' => 'x']])), 'calendar_create (editor) without permission is denied');
            },
        );

        $this->securityContext->runAs(
            $noCalendar,
            function () use ($runner, $noCalendarRunner): void {
                $runner->assert('permission_denied' === $this->error($noCalendarRunner->call('event_list')), 'event_list without the calendar module is denied');
            },
        );
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
