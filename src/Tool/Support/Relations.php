<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Support;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Many-to-many fields, e.g. the categories and tags of a news item
 * (codefog/contao-haste) or fields a DCA adjuster describes under
 * DcaSchema::RELATION. They have no column of their own: the values are in a
 * relation table, written by the save callback of the extension.
 */
class Relations
{
    private const TITLE_COLUMNS = ['title', 'name', 'headline'];

    /**
     * @param object|null $manager Codefog\HasteBundle\DcaRelationsManager
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly DcaSchema $schema,
        private readonly object|null $manager = null,
    ) {
    }

    /**
     * The relation fields of a loaded DCA that have no column.
     *
     * @return list<string>
     */
    public function fields(string $table): array
    {
        return array_values(array_filter(array_map('strval', array_keys($this->schema->fields($table))), fn (string $field): bool => null !== $this->relation($table, $field)));
    }

    /**
     * @return array{table: string, reference: string, reference_field: string, related_table: string, related_field: string, field: string, order?: string}|null
     */
    public function relation(string $table, string $field): array|null
    {
        $config = $this->schema->field($table, $field) ?? [];

        $relation = $config[DcaSchema::RELATION] ?? null;

        if (null === $relation) {
            if (null === $this->manager || isset($config['sql']) || 'haste-ManyToMany' !== ($config['relation']['type'] ?? null) || !method_exists($this->manager, 'getRelation')) {
                return null;
            }

            $relation = $this->manager->getRelation($table, $field);
        }

        if (!\is_array($relation)) {
            return null;
        }

        $result = [];

        foreach (['table', 'reference', 'reference_field', 'related_table', 'related_field', 'field'] as $key) {
            if (!\is_string($relation[$key] ?? null)) {
                return null;
            }

            $result[$key] = $relation[$key];
        }

        // Only described by DCA adjusters
        if (isset($config[DcaSchema::RELATION]) && \is_string($relation['order'] ?? null)) {
            $result['order'] = $relation['order'];
        }

        return $result;
    }

    /**
     * The order of the values matters and is stored.
     */
    public function isOrdered(string $table, string $field): bool
    {
        return isset($this->relation($table, $field)['order']);
    }

    /**
     * The related values (usually IDs) of a record.
     *
     * @param array<string, mixed> $row
     *
     * @return list<string>
     */
    public function values(string $table, string $field, array $row): array
    {
        $relation = $this->relation($table, $field);

        if (null === $relation || !isset($row[$relation['reference']])) {
            return [];
        }

        $related = $this->connection->quoteIdentifier($relation['related_field']);

        return array_map(
            'strval',
            $this->connection->fetchFirstColumn(
                \sprintf('SELECT %s FROM %s WHERE %s = ? ORDER BY %s', $related, $this->connection->quoteIdentifier($relation['table']), $this->connection->quoteIdentifier($relation['reference_field']), isset($relation['order']) ? $this->connection->quoteIdentifier($relation['order']) : $related),
                [$row[$relation['reference']]],
            ),
        );
    }

    /**
     * The related records of a record with their title.
     *
     * @param array<string, mixed> $row
     *
     * @return list<array{id: int|string, title: string|null}>
     */
    public function present(string $table, string $field, array $row): array
    {
        $values = $this->values($table, $field, $row);
        $relation = $this->relation($table, $field);

        if ([] === $values || null === $relation) {
            return [];
        }

        $titles = [];
        $key = $relation['field'];

        foreach ($this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %s WHERE %s IN (?)', $this->connection->quoteIdentifier($relation['related_table']), $this->connection->quoteIdentifier($key)), [$values], [ArrayParameterType::STRING]) as $related) {
            foreach (self::TITLE_COLUMNS as $column) {
                if ('' !== (string) ($related[$column] ?? '')) {
                    $titles[(string) $related[$key]] = html_entity_decode((string) $related[$column], ENT_QUOTES | ENT_HTML5, 'UTF-8');

                    break;
                }
            }
        }

        return array_map(static fn (string $value): array => ['id' => ctype_digit($value) ? (int) $value : $value, 'title' => $titles[$value] ?? null], $values);
    }

    /**
     * Removes the related values before the save callback of haste stores the new
     * ones. Haste does the same, but only once per record and PHP process.
     *
     * @param array<string, mixed> $row
     */
    public function clear(string $table, string $field, array $row): void
    {
        $relation = $this->relation($table, $field);

        // The callbacks of other extensions compare the old and new values themselves
        if (isset($this->schema->field($table, $field)[DcaSchema::RELATION])) {
            return;
        }

        if (null !== $relation && isset($row[$relation['reference']])) {
            $this->connection->delete($relation['table'], [$relation['reference_field'] => $row[$relation['reference']]]);
        }
    }

    /**
     * Records whose relation field points to one of the values.
     *
     * @param list<string> $values
     *
     * @return list<array{0: array<string, mixed>, 1: string}> the record and the value found
     */
    public function findReferences(string $table, string $field, array $values): array
    {
        $relation = $this->relation($table, $field);

        if (null === $relation || [] === $values) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(
            \sprintf(
                'SELECT s.*, r.%s AS mcp_related FROM %s s INNER JOIN %s r ON r.%s = s.%s WHERE r.%s IN (?)',
                $this->connection->quoteIdentifier($relation['related_field']),
                $this->connection->quoteIdentifier($table),
                $this->connection->quoteIdentifier($relation['table']),
                $this->connection->quoteIdentifier($relation['reference_field']),
                $this->connection->quoteIdentifier($relation['reference']),
                $this->connection->quoteIdentifier($relation['related_field']),
            ),
            [$values],
            [ArrayParameterType::STRING],
        );

        return array_map(
            static function (array $row): array {
                $value = (string) $row['mcp_related'];
                unset($row['mcp_related']);

                return [$row, $value];
            },
            $rows,
        );
    }
}
