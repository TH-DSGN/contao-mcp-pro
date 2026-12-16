<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Member;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class MemberGroupUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'member_group_update';
    }

    public function getDescription(): string
    {
        return 'Changes a member group (tl_member_group), e.g. its name, redirect after login or deactivation. Only the passed fields change; each save creates a version.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return MemberEntities::group();
    }
}
