<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Member;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class MemberGroupGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'member_group_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one member group (tl_member_group), e.g. the redirect page after login. Find the ID with member_group_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return MemberEntities::group();
    }
}
