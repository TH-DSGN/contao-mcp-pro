<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Entity;

use Doctrine\DBAL\Query\QueryBuilder;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\ListArguments;
use ThDsgn\ContaoMcpBundle\Tool\Support\RecordPresenter;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Lists the records of a table the user may read, optionally of one parent.
 * Filters run in SQL, the permission check per record through Contao's voters.
 */
abstract class EntityListTool extends AbstractEntityTool
{
    public function getInputSchema(): array
    {
        $definition = $this->definition();
        $properties = [];

        if (null !== $definition->parentArgument) {
            $properties[$definition->parentArgument] = [...$this->parentProperty(), 'description' => \sprintf('Only %s of this %s.', $definition->plural, (string) $definition->parentLabel)];
        }

        $filters = [];

        foreach ($definition->filters as $name => $filter) {
            $filters[$name] = $filter->schema;
        }

        return [
            'type' => 'object',
            'properties' => [
                ...$properties,
                ...$this->extraProperties(),
                ...ListArguments::schemaProperties(implode(', ', $definition->searchColumns), $filters),
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return $this->annotations('List '.$this->definition()->plural, true);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $definition = $this->definition();
        $list = ListArguments::fromArguments($arguments);
        $qb = $this->services->connection->createQueryBuilder()->select('*')->from($definition->table);

        if (null !== $definition->parentArgument && isset($arguments[$definition->parentArgument])) {
            $parentId = (int) $arguments[$definition->parentArgument];
            $this->fetchParent($parentId);

            $qb->andWhere('pid = :pid')->setParameter('pid', $parentId);
        }

        foreach ($list->filters as $name => $value) {
            $filter = $definition->filters[$name] ?? null;

            if (null === $filter) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Unknown filter "%s".', $name), 'Allowed filters: '.implode(', ', array_keys($definition->filters)).'.');
            }

            $filter->apply($qb, $value);
        }

        $this->applyExtra($qb, $arguments);

        if (null !== $list->q && [] !== $definition->searchColumns) {
            $like = array_map(static fn (string $column): string => $column.' LIKE :q', $definition->searchColumns);
            $qb->andWhere('('.implode(' OR ', $like).')')->setParameter('q', '%'.addcslashes($list->q, '%_\\').'%');
        }

        if (null !== $list->updatedAfter) {
            $qb->andWhere('tstamp > :updatedAfter')->setParameter('updatedAfter', $list->updatedAfter);
        }

        if (null !== $list->updatedBefore) {
            $qb->andWhere('tstamp < :updatedBefore')->setParameter('updatedBefore', $list->updatedBefore);
        }

        foreach ($definition->orderBy as [$column, $direction]) {
            $qb->addOrderBy($column, $direction);
        }

        $rows = array_values(array_filter($this->services->guard->filterReadable($definition->table, $qb->executeQuery()->fetchAllAssociative()), $this->isVisible(...)));
        $page = $list->paginate($rows);
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $page['items']);
        $counts = [];

        foreach ($definition->counts as $key => $child) {
            $counts[$key] = $this->countChildren($child, $ids);
        }

        $page['items'] = array_map(
            function (array $row) use ($counts): array {
                $item = $this->item($row);

                foreach ($counts as $key => $byId) {
                    $item[$key] = $byId[(int) $row['id']] ?? 0;
                }

                return $item;
            },
            $page['items'],
        );

        return [...$page, '_untrusted_fields' => $this->untrustedListFields()];
    }

    /**
     * Additional top-level arguments, e.g. a date range.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function extraProperties(): array
    {
        return [];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @throws ToolException
     */
    protected function applyExtra(QueryBuilder $qb, array $arguments): void
    {
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    protected function item(array $row): array
    {
        $definition = $this->definition();
        $item = ['id' => (int) $row['id']];

        if (null !== $definition->parentTable) {
            $item['pid'] = (int) $row['pid'];
        }

        foreach ($definition->listColumns as $key => $column) {
            $item[$key] = $this->services->presenter->value($definition->table, $column, $row[$column] ?? null);
        }

        $item['updated_at'] = RecordPresenter::isoDate($row['tstamp'] ?? null);

        return $item;
    }

    /**
     * @return list<string>
     */
    protected function untrustedListFields(): array
    {
        $definition = $this->definition();
        $columns = $this->services->presenter->untrustedFields($definition->table, array_values($definition->listColumns));

        return array_keys(array_filter($definition->listColumns, static fn (string $column): bool => \in_array($column, $columns, true)));
    }
}
