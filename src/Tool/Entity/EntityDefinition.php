<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Entity;

/**
 * Describes a Contao table for the generic list, get, create, update and delete
 * tools: its back end module, optional bundle, parent table, list columns,
 * filters and the most used fields.
 */
final class EntityDefinition
{
    public readonly string $plural;

    /**
     * @param string                                               $label          singular, e.g. "event"
     * @param array<string, string>                                $listColumns    output key => column
     * @param list<string>                                         $searchColumns  columns searched by "q"
     * @param array<string, EntityFilter>                          $filters
     * @param list<array{0: string, 1: string}>                    $orderBy        column and direction
     * @param array<string, array<string, mixed>>                  $fieldSchema    the most used fields for the write schemas
     * @param array<string, mixed>                                 $createDefaults field values for new records unless passed
     * @param array<string, array{table: string, ptable?: string}> $counts         output key => child records counted per record
     * @param string|null                                          $permission     Contao permission needed besides the module, e.g. ContaoCorePermissions::USER_CAN_ACCESS_LAYOUTS
     */
    public function __construct(
        public readonly string $table,
        public readonly string $label,
        public readonly string $module,
        public readonly string $listTool,
        public readonly string $getTool,
        public readonly array $listColumns,
        public readonly array $searchColumns,
        public readonly string|null $bundle = null,
        public readonly string|null $package = null,
        public readonly string|null $parentTable = null,
        public readonly string|null $parentArgument = null,
        public readonly string|null $parentLabel = null,
        public readonly string|null $parentListTool = null,
        public readonly array $filters = [],
        public readonly array $orderBy = [['id', 'ASC']],
        public readonly array $fieldSchema = [],
        public readonly array $createDefaults = [],
        public readonly array $counts = [],
        public readonly bool $sortable = false,
        string|null $plural = null,
        public readonly string|null $permission = null,
        public readonly string|null $permissionLabel = null,
    ) {
        $this->plural = $plural ?? $label.'s';
    }

    /**
     * The tables whose DCA the tools need, parents first.
     *
     * @return list<string>
     */
    public function tables(): array
    {
        return null === $this->parentTable ? [$this->table] : [$this->parentTable, $this->table];
    }
}
