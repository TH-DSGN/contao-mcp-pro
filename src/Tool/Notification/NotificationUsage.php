<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;

/**
 * Forms and modules that send a notification. Deleting a used notification would
 * silently stop their e-mails.
 */
final class NotificationUsage
{
    /**
     * Columns that point to a notification, with the column of the record name.
     */
    private const REFERENCES = [
        'tl_form' => ['type' => 'form', 'name' => 'title', 'columns' => ['nc_notification']],
        'tl_module' => ['type' => 'module', 'name' => 'name', 'columns' => ['nc_notification', 'nc_activation_notification']],
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
    ) {
    }

    /**
     * All usages, including records the user cannot see (those without title).
     *
     * @return list<array{type: string, id: int, title: string|null, field: string}>
     */
    public function find(int $notificationId): array
    {
        $schema = $this->connection->createSchemaManager();
        $usages = [];

        foreach (self::REFERENCES as $table => $reference) {
            if (!$schema->tablesExist([$table])) {
                continue;
            }

            $existing = array_map(static fn ($column): string => strtolower($column->getName()), $schema->listTableColumns($table));
            $this->guard->loadDca($table);

            foreach ($reference['columns'] as $column) {
                if (!\in_array(strtolower($column), $existing, true)) {
                    continue;
                }

                foreach ($this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %s WHERE %s = ? ORDER BY id', $table, $this->connection->quoteIdentifier($column)), [$notificationId]) as $row) {
                    $usages[] = [
                        'type' => $reference['type'],
                        'id' => (int) $row['id'],
                        'title' => $this->guard->canRead($table, $row) ? (string) $row[$reference['name']] : null,
                        'field' => $column,
                    ];
                }
            }
        }

        return $usages;
    }

    /**
     * @param list<array{type: string, id: int, title: string|null, field: string}> $usages
     */
    public static function describe(array $usages): string
    {
        return implode(
            ', ',
            array_map(
                static fn (array $usage): string => null === $usage['title'] ? \sprintf('%s %d (not visible to you)', $usage['type'], $usage['id']) : \sprintf('%s "%s" (ID %d)', $usage['type'], $usage['title'], $usage['id']),
                $usages,
            ),
        );
    }
}
