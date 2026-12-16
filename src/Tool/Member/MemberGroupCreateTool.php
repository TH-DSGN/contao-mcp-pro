<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Member;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class MemberGroupCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'member_group_create';
    }

    public function getDescription(): string
    {
        return 'Creates a member group (tl_member_group). Then add members with member_update (groups) and protect pages or archives with the group.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return MemberEntities::group();
    }
}
