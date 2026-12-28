<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Node;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class NodeGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'node_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one node. Its content elements: content_list with ptable tl_node.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NodeEntities::node();
    }
}
