<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Member;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class MemberUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'member_update';
    }

    public function getDescription(): string
    {
        return 'Changes the profile of a front end member (tl_member), e.g. address, e-mail, member groups or deactivation (disable). Only the passed fields change; each save creates a version. Passwords cannot be read or set.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return MemberEntities::member();
    }
}
