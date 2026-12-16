<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Member;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class MemberGroupDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'member_group_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a member group. Members keep their other groups; pages protected only by this group may become inaccessible. Stored in the back end undo list ("Restore"). Run with dry_run first.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return MemberEntities::group();
    }
}
