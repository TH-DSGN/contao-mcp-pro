<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository;

use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Entity\AccessTokenEntity;

class AccessTokenRepository implements AccessTokenRepositoryInterface
{
    public function __construct(private readonly TokenStore $store)
    {
    }

    public function getNewToken(ClientEntityInterface $clientEntity, array $scopes, string|null $userIdentifier = null): AccessTokenEntityInterface
    {
        $token = new AccessTokenEntity();
        $token->setClient($clientEntity);
        if (null !== $userIdentifier && '' !== $userIdentifier) {
            $token->setUserIdentifier($userIdentifier);
        }

        foreach ($scopes as $scope) {
            $token->addScope($scope);
        }

        return $token;
    }

    public function persistNewAccessToken(AccessTokenEntityInterface $accessTokenEntity): void
    {
        $this->store->persist(TokenStore::TYPE_ACCESS, $accessTokenEntity->getIdentifier(), $accessTokenEntity->getClient(), $accessTokenEntity->getUserIdentifier(), $accessTokenEntity->getExpiryDateTime());
    }

    public function revokeAccessToken(string $tokenId): void
    {
        $this->store->revoke(TokenStore::TYPE_ACCESS, $tokenId);
    }

    public function isAccessTokenRevoked(string $tokenId): bool
    {
        return $this->store->isRevoked(TokenStore::TYPE_ACCESS, $tokenId);
    }
}
