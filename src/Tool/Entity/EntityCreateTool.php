<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Entity;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Creates a record through the central writer (DCA validation, callbacks,
 * versions, log).
 */
abstract class EntityCreateTool extends AbstractEntityTool
{
    public function getInputSchema(): array
    {
        $definition = $this->definition();
        $properties = [];
        $required = ['fields'];

        if (null !== $definition->parentArgument) {
            $properties[$definition->parentArgument] = $this->parentProperty();

            array_unshift($required, $definition->parentArgument);
        }

        return [
            'type' => 'object',
            'properties' => [
                ...$properties,
                ...$definition->sortable ? ['position' => WriteSchema::position($definition->plural.' of the '.(string) $definition->parentLabel)] : [],
                'fields' => WriteSchema::fields($definition->table, $definition->getTool, $definition->fieldSchema),
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => $required,
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return $this->annotations('Create '.$this->definition()->label, false, false, false);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $definition = $this->definition();
        $core = [];

        if (null !== $definition->parentArgument) {
            if (!isset($arguments[$definition->parentArgument])) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Pass the %s in "%s".', (string) $definition->parentLabel, $definition->parentArgument), \sprintf('Call %s to find it.', (string) $definition->parentListTool));
            }

            $core['pid'] = (int) $this->fetchParent((int) $arguments[$definition->parentArgument])['id'];
        }

        $fields = [...$definition->createDefaults, ...WriteSchema::fieldsArgument($arguments)];

        $position = $definition->sortable ? WriteSchema::positionArgument($arguments) : null;

        return WriteSchema::response($this->services->writer->create($definition->table, $core, $fields, $context, (bool) ($arguments['dry_run'] ?? false), $position));
    }
}
