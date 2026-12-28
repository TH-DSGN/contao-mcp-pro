<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Node;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Entity\AbstractEntityTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class NodeCreateTool extends AbstractEntityTool
{
    public function getName(): string
    {
        return 'node_create';
    }

    public function getDescription(): string
    {
        return 'Creates a node: a reusable content block (type "content") or a folder. Then fill it with content_create or content_create_tree (parent_table tl_node) and show it with a content element {"type": "nodes", "nodes": [id]}.';
    }

    public function getInputSchema(): array
    {
        $definition = $this->definition();

        return [
            'type' => 'object',
            'properties' => [
                'parent_id' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Folder node; 0 for the top level.'],
                'position' => WriteSchema::position('nodes'),
                'fields' => WriteSchema::fields($definition->table, $definition->getTool, $definition->fieldSchema),
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['fields'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return $this->annotations('Create node', false, false, false);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $parentId = (int) ($arguments['parent_id'] ?? 0);

        if ($parentId > 0) {
            NodeEntities::requireFolder($this->fetchReadable($parentId));
        } else {
            NodeEntities::requireRootPermission($this->services->guard->isGranted(...));
        }

        $fields = [...$this->definition()->createDefaults, ...WriteSchema::fieldsArgument($arguments)];

        return WriteSchema::response($this->services->writer->create(NodeEntities::TABLE, ['pid' => $parentId], $fields, $context, (bool) ($arguments['dry_run'] ?? false), WriteSchema::positionArgument($arguments)));
    }

    protected function createDefinition(): EntityDefinition
    {
        return NodeEntities::node();
    }
}
