<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Repositories\ScopeRepositoryInterface;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Entity\ScopeEntity;

/**
 * Every token gets the single scope "mcp"; unknown requested scopes are ignored
 * instead of failing the flow.
 */
class ScopeRepository implements ScopeRepositoryInterface
{
    public function getScopeEntityByIdentifier(string $identifier): ScopeEntityInterface|null
    {
        return new ScopeEntity(ScopeEntity::MCP);
    }

    public function finalizeScopes(array $scopes, string $grantType, ClientEntityInterface $clientEntity, string|null $userIdentifier = null, string|null $authCodeId = null): array
    {
        return [new ScopeEntity(ScopeEntity::MCP)];
    }
}
