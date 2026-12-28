<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Node;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class NodeDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'node_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a node with its content elements, a folder with all nodes in it, into the back end undo list. Refused with blocked_by_usage while elements, modules or insert tags show it. Try dry_run first.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NodeEntities::node();
    }
}
