<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth;

/**
 * Authentication failed. The message is safe to send to the client.
 */
final class AuthenticationException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 401,
        public readonly string $errorCode = 'invalid_token',
    ) {
        parent::__construct($message);
    }
}
