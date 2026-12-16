<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Member;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class MemberListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'member_list';
    }

    public function getDescription(): string
    {
        return 'Lists front end members (tl_member) with name, e-mail, groups and whether they may log in. Filter by member group (group_id), search by name, e-mail, username or company. Passwords are never returned. Next: member_get or member_update.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return MemberEntities::member();
    }
}
