<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Calendar;

use Doctrine\DBAL\Query\QueryBuilder;
use ThDsgn\ContaoMcpBundle\Tool\Entity\DateArgument;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;
use ThDsgn\ContaoMcpBundle\Tool\Support\RecordPresenter;

final class EventListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'event_list';
    }

    public function getDescription(): string
    {
        return 'Lists events (tl_calendar_events) the user may edit, newest first, optionally of one calendar and within a date range (from/to; recurring events count if a repetition falls into the range). Use event_get for details and content_list (parent_table tl_calendar_events) for the description.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return CalendarEntities::event();
    }

    protected function item(array $row): array
    {
        // startTime and endTime hold the full timestamps (date and time)
        return [...parent::item($row), 'start' => RecordPresenter::isoDate($row['startTime'] ?? null), 'end' => RecordPresenter::isoDate($row['endTime'] ?? null)];
    }

    protected function extraProperties(): array
    {
        return DateArgument::rangeProperties('events that take place');
    }

    protected function applyExtra(QueryBuilder $qb, array $arguments): void
    {
        if (isset($arguments['from'])) {
            $qb->andWhere("(endTime >= :from OR (recurring = '1' AND repeatEnd >= :from))")->setParameter('from', DateArgument::timestamp($arguments['from'], false));
        }

        if (isset($arguments['to'])) {
            $qb->andWhere('startTime <= :to')->setParameter('to', DateArgument::timestamp($arguments['to'], true));
        }
    }
}
