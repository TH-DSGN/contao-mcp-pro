<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth\Entity;

use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Entities\Traits\EntityTrait;
use League\OAuth2\Server\Entities\Traits\ScopeTrait;

/**
 * The only scope: "mcp". What a user may do is decided by Contao's permissions,
 * not by OAuth scopes.
 */
final class ScopeEntity implements ScopeEntityInterface
{
    use EntityTrait;
    use ScopeTrait;

    public const MCP = 'mcp';

    /**
     * @param non-empty-string $identifier
     */
    public function __construct(string $identifier = self::MCP)
    {
        $this->setIdentifier($identifier);
    }
}
