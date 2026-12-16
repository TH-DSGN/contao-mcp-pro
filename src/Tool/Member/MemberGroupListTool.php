<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Member;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class MemberGroupListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'member_group_list';
    }

    public function getDescription(): string
    {
        return 'Lists the member groups (tl_member_group). Use the IDs in the groups field of members, for protected pages and for protected news or event archives. Next: member_list with group_id.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return MemberEntities::group();
    }
}
