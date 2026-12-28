<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Node;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class NodeListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'node_list';
    }

    public function getDescription(): string
    {
        return 'Lists nodes (tl_node, terminal42/contao-node): reusable content blocks and their folders, with the number of content elements. Show one with a content element {"type": "nodes", "nodes": [id]} or the insert tag {{insert_node::id}}.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NodeEntities::node();
    }
}
