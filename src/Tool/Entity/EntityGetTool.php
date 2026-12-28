<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Entity;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

/**
 * Returns all relevant settings of one record with Contao's field names.
 */
abstract class EntityGetTool extends AbstractEntityTool
{
    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['id' => $this->idProperty()],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return $this->annotations('Get '.$this->definition()->label, true);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $definition = $this->definition();
        $row = $this->fetchReadable((int) ($arguments['id'] ?? 0));

        [$record, $untrusted] = $this->services->presenter->present($definition->table, $row);

        if (null !== $definition->parentTable) {
            $parent = $this->services->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE id = ?', $definition->parentTable), [(int) $row['pid']]);

            // "calendar_id" => "calendar"
            $key = preg_replace('/_id$/', '', (string) $definition->parentArgument) ?? 'parent';
            $record[$key] = false === $parent ? null : ['id' => (int) $parent['id'], 'title' => (string) ($parent['title'] ?? $parent['name'] ?? '')];
            $untrusted[] = $key;
        }

        foreach ($definition->counts as $key => $child) {
            $record[$key] = $this->countChildren($child, [(int) $row['id']])[(int) $row['id']] ?? 0;
        }

        return [...$record, ...$this->extra($row), '_untrusted_fields' => $untrusted];
    }

    /**
     * Additional derived values.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    protected function extra(array $row): array
    {
        return [];
    }
}
