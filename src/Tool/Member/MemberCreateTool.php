<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Member;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class MemberCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'member_create';
    }

    public function getDescription(): string
    {
        return 'Creates a front end member (tl_member), e.g. with name, e-mail and member groups. Passwords cannot be set through MCP: members with login need a password from the back end or "forgot password". No e-mail is sent.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return MemberEntities::member();
    }
}
