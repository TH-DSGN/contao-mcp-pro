<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Member;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class MemberDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'member_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a front end member. The record is stored in the back end undo list ("Restore"). To block access without deleting, set disable with member_update instead. Run with dry_run first.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return MemberEntities::member();
    }
}
