<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Security;

use Contao\BackendUser;

/**
 * Decides whether a back end user may use the MCP server at all.
 *
 * Administrators always may. Everybody else needs the "allow MCP access"
 * permission, either on the user or on one of their groups. Contao merges group
 * permissions into the user (registered in $GLOBALS['TL_PERMISSIONS']), so the
 * inheritance rules of the back end apply unchanged.
 */
class McpAccessChecker
{
    public function hasAccess(BackendUser $user): bool
    {
        if ($user->isAdmin) {
            return true;
        }

        $value = $user->__get('mcp_access');

        return \in_array('1', array_map('strval', \is_array($value) ? $value : [$value]), true);
    }
}
