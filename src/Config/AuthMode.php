<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Config;

/**
 * Authentication modes of the endpoint: "oauth" accepts OAuth access tokens and
 * personal API tokens, "token" only personal API tokens, and "none" no
 * credentials at all (loopback requests during local development only).
 */
enum AuthMode: string
{
    case OAuth = 'oauth';
    case Token = 'token';
    case None = 'none';
}
