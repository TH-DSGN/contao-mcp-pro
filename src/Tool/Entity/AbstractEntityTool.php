<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Entity;

use Doctrine\DBAL\ArrayParameterType;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ExtensionToolInterface;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Base of the generic tools for one Contao table. Concrete tools only name the
 * tool, describe it and return their EntityDefinition.
 */
abstract class AbstractEntityTool implements ExtensionToolInterface
{
    private EntityDefinition|null $definition = null;

    public function __construct(protected readonly EntityServices $services)
    {
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function getRequiredExtension(): array|null
    {
        $definition = $this->definition();

        return null === $definition->bundle ? null : ['bundle' => $definition->bundle, 'package' => (string) $definition->package];
    }

    abstract protected function createDefinition(): EntityDefinition;

    protected function definition(): EntityDefinition
    {
        return $this->definition ??= $this->createDefinition();
    }

    /**
     * Checks the bundle and the back end module and loads the DCAs.
     *
     * @throws ToolException
     */
    protected function prepare(): void
    {
        $definition = $this->definition();

        if (null !== $definition->bundle) {
            $this->services->extensions->require($definition->bundle, (string) $definition->package);
        }

        foreach ($definition->tables() as $table) {
            $this->services->guard->loadDca($table);
        }

        $this->services->guard->denyUnlessModule($definition->module);

        if (null !== $definition->permission && !$this->services->guard->isGranted($definition->permission)) {
            throw new ToolException(ErrorCode::PermissionDenied, \sprintf('You have no permission for %s.', $definition->permissionLabel ?? $definition->plural), 'Ask an administrator to grant it in your user or group settings.');
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ToolException
     */
    protected function fetchReadable(int $id): array
    {
        $definition = $this->definition();
        $row = $this->services->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE id = ?', $definition->table), [$id]);

        if (false === $row || !$this->services->guard->canRead($definition->table, $row) || !$this->isVisible($row)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('%s %d does not exist or is not visible to you.', ucfirst($definition->label), $id), \sprintf('Call %s to see the records you can access.', $definition->listTool));
        }

        return $row;
    }

    /**
     * Additional visibility check for tables whose permissions Contao does not
     * express as a ReadAction (e.g. comments, decided by their source).
     *
     * @param array<string, mixed> $row
     */
    protected function isVisible(array $row): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ToolException
     */
    protected function fetchParent(int $id): array
    {
        $definition = $this->definition();
        $table = (string) $definition->parentTable;
        $row = $this->services->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE id = ?', $table), [$id]);

        if (false === $row || !$this->services->guard->canRead($table, $row)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('%s %d does not exist or is not visible to you.', ucfirst((string) $definition->parentLabel), $id), \sprintf('Call %s to find it.', (string) $definition->parentListTool));
        }

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    protected function idProperty(): array
    {
        return ['type' => 'integer', 'minimum' => 1, 'description' => ucfirst($this->definition()->label).' ID.'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function parentProperty(): array
    {
        return ['type' => 'integer', 'minimum' => 1, 'description' => \sprintf('ID of the %s (see %s).', (string) $this->definition()->parentLabel, (string) $this->definition()->parentListTool)];
    }

    protected function annotations(string $title, bool $readOnly, bool $destructive = false, bool $idempotent = true): ToolAnnotations
    {
        return new ToolAnnotations(title: $title, readOnlyHint: $readOnly, destructiveHint: $destructive, idempotentHint: $idempotent, openWorldHint: false);
    }

    /**
     * Number of child records per parent ID.
     *
     * @param array{table: string, ptable?: string} $child
     * @param list<int>                             $ids
     *
     * @return array<int, int>
     */
    protected function countChildren(array $child, array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $qb = $this->services->connection->createQueryBuilder()
            ->select('pid', 'COUNT(*) AS n')
            ->from($child['table'])
            ->where('pid IN (:ids)')
            ->setParameter('ids', $ids, ArrayParameterType::INTEGER)
            ->groupBy('pid')
        ;

        if (isset($child['ptable'])) {
            $qb->andWhere('ptable = :ptable')->setParameter('ptable', $child['ptable']);
        }

        $counts = [];

        foreach ($qb->executeQuery()->fetchAllAssociative() as $row) {
            $counts[(int) $row['pid']] = (int) $row['n'];
        }

        return $counts;
    }
}
