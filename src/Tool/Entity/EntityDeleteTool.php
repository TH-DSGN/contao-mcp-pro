<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Entity;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

/**
 * Deletes a record with its child records into the back end undo list.
 */
abstract class EntityDeleteTool extends AbstractEntityTool
{
    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => $this->idProperty(),
                'dry_run' => WriteSchema::DRY_RUN,
                'ignore_references' => WriteSchema::IGNORE_REFERENCES,
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return $this->annotations('Delete '.$this->definition()->label, false, true, false);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        return WriteSchema::response($this->services->writer->delete($this->definition()->table, (int) ($arguments['id'] ?? 0), $context, (bool) ($arguments['dry_run'] ?? false), (bool) ($arguments['ignore_references'] ?? false)));
    }
}
