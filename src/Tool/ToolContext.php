<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool;

use Contao\BackendUser;

/**
 * Who is calling: the authenticated back end user and the client.
 */
final class ToolContext
{
    public function __construct(
        public readonly BackendUser $user,
        public readonly string $authMethod,
        public readonly string|null $clientName = null,
    ) {
    }
}
