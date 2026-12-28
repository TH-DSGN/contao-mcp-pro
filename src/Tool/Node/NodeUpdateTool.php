<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Node;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class NodeUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'node_update';
    }

    public function getDescription(): string
    {
        return 'Changes the settings of a node, e.g. name or alias. Change its content with the content_* tools, its place with node_move. Each save creates a version.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NodeEntities::node();
    }
}
