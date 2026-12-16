<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Member;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityFilter;

/**
 * Front end members (tl_member) and member groups (tl_member_group). Passwords
 * and two-factor data are never read or written.
 */
final class MemberEntities
{
    public static function member(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_member',
            label: 'member',
            module: 'member',
            listTool: 'member_list',
            getTool: 'member_get',
            listColumns: [
                'firstname' => 'firstname',
                'lastname' => 'lastname',
                'email' => 'email',
                'company' => 'company',
                'username' => 'username',
                'login' => 'login',
                'groups' => 'groups',
                'disable' => 'disable',
            ],
            searchColumns: ['firstname', 'lastname', 'email', 'username', 'company', 'city'],
            filters: [
                'group_id' => EntityFilter::serializedContains('`groups`', 'Only members of this member group (see member_group_list).'),
                'login' => EntityFilter::boolean('login', 'Only members who may log in.'),
                'disable' => EntityFilter::boolean('disable', 'Only deactivated members.'),
            ],
            orderBy: [['lastname', 'ASC'], ['firstname', 'ASC'], ['id', 'ASC']],
            fieldSchema: [
                'firstname' => ['type' => 'string'],
                'lastname' => ['type' => 'string'],
                'email' => ['type' => 'string', 'description' => 'E-mail address (required, unique).'],
                'company' => ['type' => 'string'],
                'street' => ['type' => 'string'],
                'postal' => ['type' => 'string'],
                'city' => ['type' => 'string'],
                'country' => ['type' => 'string', 'description' => 'ISO country code in lowercase, e.g. "de".'],
                'phone' => ['type' => 'string'],
                'language' => ['type' => 'string', 'description' => 'Language code, e.g. "de".'],
                'dateOfBirth' => ['type' => 'string', 'format' => 'date'],
                'groups' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Member group IDs (see member_group_list).'],
                'login' => ['type' => 'boolean', 'description' => 'Allow login. Needs a username and a password; passwords cannot be set through MCP, so enable login in the back end or let the member use "forgot password".'],
                'username' => ['type' => 'string', 'description' => 'Unique login name (needs login).'],
                'disable' => ['type' => 'boolean', 'description' => 'Deactivate the member.'],
                'start' => ['type' => 'string', 'description' => 'Active from (date and time).'],
                'stop' => ['type' => 'string', 'description' => 'Active until (date and time).'],
            ],
        );
    }

    public static function group(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_member_group',
            label: 'member group',
            module: 'mgroup',
            listTool: 'member_group_list',
            getTool: 'member_group_get',
            listColumns: ['name' => 'name', 'redirect' => 'redirect', 'jump_to' => 'jumpTo', 'disable' => 'disable'],
            searchColumns: ['name'],
            filters: ['disable' => EntityFilter::boolean('disable', 'Only deactivated groups.')],
            orderBy: [['name', 'ASC']],
            fieldSchema: [
                'name' => ['type' => 'string', 'description' => 'Group name (required).'],
                'redirect' => ['type' => 'boolean', 'description' => 'Redirect members of this group after login (jumpTo).'],
                'jumpTo' => ['type' => 'integer', 'description' => 'ID of the page to redirect to after login.'],
                'disable' => ['type' => 'boolean'],
                'start' => ['type' => 'string'],
                'stop' => ['type' => 'string'],
            ],
        );
    }
}
