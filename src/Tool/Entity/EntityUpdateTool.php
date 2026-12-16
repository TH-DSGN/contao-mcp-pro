<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Entity;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

/**
 * Changes the passed fields of a record; each save creates a version.
 */
abstract class EntityUpdateTool extends AbstractEntityTool
{
    public function getInputSchema(): array
    {
        $definition = $this->definition();

        return [
            'type' => 'object',
            'properties' => [
                'id' => $this->idProperty(),
                'fields' => WriteSchema::fields($definition->table, $definition->getTool, $definition->fieldSchema),
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['id', 'fields'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return $this->annotations('Update '.$this->definition()->label, false);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        return WriteSchema::response($this->services->writer->update($this->definition()->table, (int) ($arguments['id'] ?? 0), WriteSchema::fieldsArgument($arguments), $context, (bool) ($arguments['dry_run'] ?? false)));
    }
}
