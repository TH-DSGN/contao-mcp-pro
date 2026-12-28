<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Node;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Entity\AbstractEntityTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class NodeMoveTool extends AbstractEntityTool
{
    public function getName(): string
    {
        return 'node_move';
    }

    public function getDescription(): string
    {
        return 'Moves a node (a folder with everything in it) into another folder and/or to another position.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => $this->idProperty(),
                'parent_id' => ['type' => 'integer', 'minimum' => 0, 'description' => 'New folder, 0 for the top level; omit to only change the position.'],
                'position' => WriteSchema::position('nodes'),
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return $this->annotations('Move node', false, false, false);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $row = $this->fetchReadable((int) ($arguments['id'] ?? 0));
        $core = [];

        if (isset($arguments['parent_id'])) {
            $core['pid'] = (int) $arguments['parent_id'];

            if ($core['pid'] > 0) {
                NodeEntities::requireFolder($this->fetchReadable($core['pid']));
            } elseif ((int) $row['pid'] > 0) {
                NodeEntities::requireRootPermission($this->services->guard->isGranted(...));
            }
        }

        return WriteSchema::response($this->services->writer->move(NodeEntities::TABLE, (int) $row['id'], $core, $context, (bool) ($arguments['dry_run'] ?? false), WriteSchema::positionArgument($arguments)));
    }

    protected function createDefinition(): EntityDefinition
    {
        return NodeEntities::node();
    }
}
