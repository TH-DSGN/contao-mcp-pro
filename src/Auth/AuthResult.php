<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth;

use Contao\BackendUser;

final class AuthResult
{
    public function __construct(
        public readonly BackendUser $user,
        public readonly string $method,
        public readonly string|null $clientName = null,
    ) {
    }
}
