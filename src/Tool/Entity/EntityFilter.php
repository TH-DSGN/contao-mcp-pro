<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Entity;

use Doctrine\DBAL\Query\QueryBuilder;

/**
 * A list filter: its JSON schema and how it narrows the SQL query.
 */
final class EntityFilter
{
    private static int $counter = 0;

    /**
     * @param array<string, mixed>                        $schema
     * @param \Closure(QueryBuilder, mixed, string): void $apply  receives the query, the value and a unique parameter name
     */
    public function __construct(
        public readonly array $schema,
        private readonly \Closure $apply,
    ) {
    }

    public static function boolean(string $column, string|null $description = null): self
    {
        $schema = ['type' => 'boolean'];

        if (null !== $description) {
            $schema['description'] = $description;
        }

        return new self(
            $schema,
            static function (QueryBuilder $qb, mixed $value, string $param) use ($column): void {
                $qb->andWhere($value ? \sprintf("%s = '1'", $column) : \sprintf("(%s = '' OR %s = '0' OR %s IS NULL)", $column, $column, $column));
            },
        );
    }

    /**
     * @param array<string, mixed> $schema
     */
    public static function equals(string $column, array $schema): self
    {
        return new self(
            $schema,
            static function (QueryBuilder $qb, mixed $value, string $param) use ($column): void {
                $qb->andWhere(\sprintf('%s = :%s', $column, $param))->setParameter($param, \is_bool($value) ? (int) $value : $value);
            },
        );
    }

    /**
     * Matches an ID in a serialized list of strings, e.g. the member groups
     * a:1:{i:0;s:1:"3";}.
     */
    public static function serializedContains(string $column, string $description): self
    {
        return new self(
            ['type' => 'integer', 'minimum' => 1, 'description' => $description],
            static function (QueryBuilder $qb, mixed $value, string $param) use ($column): void {
                $id = (string) (int) $value;

                $qb->andWhere(\sprintf('%s LIKE :%s', $column, $param))->setParameter($param, '%s:'.\strlen($id).':"'.$id.'";%');
            },
        );
    }

    public function apply(QueryBuilder $qb, mixed $value): void
    {
        ($this->apply)($qb, $value, 'filter'.++self::$counter);
    }
}
