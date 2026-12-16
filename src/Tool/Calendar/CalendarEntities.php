<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Calendar;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityFilter;

/**
 * Calendars (tl_calendar) and events (tl_calendar_events) of contao/calendar-bundle.
 */
final class CalendarEntities
{
    public const BUNDLE = 'ContaoCalendarBundle';

    public const PACKAGE = 'contao/calendar-bundle';

    public static function calendar(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_calendar',
            label: 'calendar',
            module: 'calendar',
            listTool: 'calendar_list',
            getTool: 'calendar_get',
            listColumns: ['title' => 'title', 'jump_to' => 'jumpTo', 'protected' => 'protected'],
            searchColumns: ['title'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            filters: ['protected' => EntityFilter::boolean('protected', 'Only calendars restricted to member groups.')],
            orderBy: [['title', 'ASC']],
            fieldSchema: [
                'title' => ['type' => 'string', 'description' => 'Calendar title (required).'],
                'jumpTo' => ['type' => 'integer', 'description' => 'ID of the page that shows the event details (event reader).'],
                'protected' => ['type' => 'boolean', 'description' => 'Restrict the calendar to member groups ("groups").'],
                'groups' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Member group IDs, if "protected".'],
            ],
            counts: ['event_count' => ['table' => 'tl_calendar_events']],
        );
    }

    public static function event(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_calendar_events',
            label: 'event',
            module: 'calendar',
            listTool: 'event_list',
            getTool: 'event_get',
            listColumns: [
                'title' => 'title',
                'alias' => 'alias',
                'start' => 'startTime',
                'end' => 'endTime',
                'add_time' => 'addTime',
                'recurring' => 'recurring',
                'location' => 'location',
                'featured' => 'featured',
                'published' => 'published',
            ],
            searchColumns: ['title', 'alias', 'location', 'teaser'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            parentTable: 'tl_calendar',
            parentArgument: 'calendar_id',
            parentLabel: 'calendar',
            parentListTool: 'calendar_list',
            filters: [
                'published' => EntityFilter::boolean('published'),
                'featured' => EntityFilter::boolean('featured'),
                'recurring' => EntityFilter::boolean('recurring'),
            ],
            orderBy: [['startTime', 'DESC'], ['id', 'DESC']],
            fieldSchema: [
                'title' => ['type' => 'string', 'description' => 'Event title (required).'],
                'alias' => ['type' => 'string', 'description' => 'Generated from the title if empty.'],
                'startDate' => ['type' => 'string', 'format' => 'date', 'description' => 'Start date, e.g. "2026-12-31" (required).'],
                'endDate' => ['type' => 'string', 'format' => 'date', 'description' => 'End date of events lasting several days.'],
                'addTime' => ['type' => 'boolean', 'description' => 'true to add start and end times; otherwise the event lasts all day.'],
                'startTime' => ['type' => 'string', 'description' => 'Start time, e.g. "18:00" (needs addTime).'],
                'endTime' => ['type' => 'string', 'description' => 'End time, e.g. "21:30" (needs addTime).'],
                'location' => ['type' => 'string'],
                'address' => ['type' => 'string'],
                'teaser' => ['type' => 'string', 'description' => 'Teaser text (HTML). The full description goes into content elements (content_create with parent_table "tl_calendar_events").'],
                'addImage' => ['type' => 'boolean'],
                'singleSRC' => ['type' => 'string', 'description' => 'Image as UUID or path (needs addImage).'],
                'recurring' => ['type' => 'boolean', 'description' => 'Repeat the event (needs repeatEach).'],
                'repeatEach' => [
                    'type' => 'object',
                    'properties' => ['value' => ['type' => 'integer', 'minimum' => 1], 'unit' => ['type' => 'string', 'enum' => ['days', 'weeks', 'months', 'years']]],
                    'description' => 'Interval, e.g. {"value": 1, "unit": "weeks"}.',
                ],
                'recurrences' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Number of repetitions; 0 = unlimited.'],
                'source' => ['type' => 'string', 'enum' => ['default', 'internal', 'article', 'external'], 'description' => 'Where the event links to; "default" shows the event reader.'],
                'url' => ['type' => 'string', 'description' => 'Target URL if source is "external".'],
                'pageTitle' => ['type' => 'string'],
                'description' => ['type' => 'string', 'description' => 'Meta description.'],
                'featured' => ['type' => 'boolean'],
                'published' => ['type' => 'boolean'],
            ],
            counts: ['content_count' => ['table' => 'tl_content', 'ptable' => 'tl_calendar_events']],
        );
    }
}
