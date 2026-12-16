<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Member;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class MemberGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'member_get';
    }

    public function getDescription(): string
    {
        return 'Returns the profile of one front end member (tl_member): address, contact data, groups, login and activation. Passwords and two-factor data are never returned. Find the ID with member_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return MemberEntities::member();
    }
}
