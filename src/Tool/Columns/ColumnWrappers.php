<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Columns;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;

/**
 * RockSolid Columns builds columns from start and stop elements in the element
 * list. The extension adds the stop element itself when a start element is saved
 * (not always, e.g. not before another column set, and not in a dry run). This
 * finds those elements and tells whether every start has its stop.
 */
class ColumnWrappers
{
    public const BUNDLE = 'RockSolidColumnsBundle';

    public const PACKAGE = 'madeyourday/contao-rocksolid-columns';

    private const STOPS = [
        'rs_columns_start' => 'rs_columns_stop',
        'rs_column_start' => 'rs_column_stop',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly Extensions $extensions,
    ) {
    }

    /**
     * The stop type of a start type, null for all other elements.
     */
    public function stopOf(string $type): string|null
    {
        return $this->extensions->has(self::BUNDLE) ? self::STOPS[$type] ?? null : null;
    }

    public function isWrapper(string $type): bool
    {
        return $this->extensions->has(self::BUNDLE) && (isset(self::STOPS[$type]) || \in_array($type, self::STOPS, true));
    }

    /**
     * The stop element the extension has just added after a new start element.
     */
    public function automaticStop(string $ptable, int $pid, int $startId, string $stopType): int|null
    {
        $rows = $this->rows($ptable, $pid);

        foreach ($rows as $i => $row) {
            if ((int) $row['id'] === $startId) {
                $next = $rows[$i + 1] ?? null;

                return null !== $next && $stopType === $next['type'] && (int) $next['id'] > $startId ? (int) $next['id'] : null;
            }
        }

        return null;
    }

    /**
     * What is wrong with the start and stop elements of a parent, null if nothing.
     *
     * @param int|null $without ignore this element, e.g. because it will be deleted
     */
    public function problem(string $ptable, int $pid, int|null $without = null): string|null
    {
        if (!$this->extensions->has(self::BUNDLE)) {
            return null;
        }

        $rows = array_filter($this->rows($ptable, $pid), static fn (array $row): bool => (int) $row['id'] !== $without);

        return self::findProblem(array_values($rows));
    }

    /**
     * @param list<array<string, mixed>> $rows elements in display order
     */
    public static function findProblem(array $rows): string|null
    {
        $open = [];

        foreach ($rows as $row) {
            $type = (string) $row['type'];

            if (isset(self::STOPS[$type])) {
                $open[] = $row;
                continue;
            }

            if (!\in_array($type, self::STOPS, true)) {
                continue;
            }

            $start = array_pop($open);

            if (null === $start) {
                return \sprintf('%s %d closes nothing, there is no open start element before it', $type, (int) $row['id']);
            }

            if (self::STOPS[(string) $start['type']] !== $type) {
                return \sprintf('%s %d comes before %s %d is closed', $type, (int) $row['id'], (string) $start['type'], (int) $start['id']);
            }
        }

        $start = array_pop($open);

        return null === $start ? null : \sprintf('%s %d has no %s', (string) $start['type'], (int) $start['id'], self::STOPS[(string) $start['type']]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $ptable, int $pid): array
    {
        return $this->connection->fetchAllAssociative('SELECT id, type FROM tl_content WHERE pid = ? AND ptable = ? ORDER BY sorting, id', [$pid, $ptable]);
    }
}
