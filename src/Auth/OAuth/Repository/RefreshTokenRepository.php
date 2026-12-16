<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository;

use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Entity\RefreshTokenEntity;

/**
 * Refresh tokens are rotated on every use. Presenting an already used refresh
 * token again revokes all tokens of that user for that client, unless it happens
 * within a short grace period (parallel refreshes of one client).
 */
class RefreshTokenRepository implements RefreshTokenRepositoryInterface
{
    public const REPLAY_GRACE_SECONDS = 60;

    public function __construct(private readonly TokenStore $store)
    {
    }

    public function getNewRefreshToken(): RefreshTokenEntityInterface|null
    {
        return new RefreshTokenEntity();
    }

    public function persistNewRefreshToken(RefreshTokenEntityInterface $refreshTokenEntity): void
    {
        $accessToken = $refreshTokenEntity->getAccessToken();

        $this->store->persist(
            TokenStore::TYPE_REFRESH,
            $refreshTokenEntity->getIdentifier(),
            $accessToken->getClient(),
            $accessToken->getUserIdentifier(),
            $refreshTokenEntity->getExpiryDateTime(),
            $accessToken->getIdentifier(),
        );
    }

    public function revokeRefreshToken(string $tokenId): void
    {
        $this->store->revoke(TokenStore::TYPE_REFRESH, $tokenId);
    }

    public function isRefreshTokenRevoked(string $tokenId): bool
    {
        $row = $this->store->find(TokenStore::TYPE_REFRESH, $tokenId);

        if (null !== $row && (int) $row['revoked_at'] > 0 && (int) $row['revoked_at'] < time() - self::REPLAY_GRACE_SECONDS) {
            // Replay of a rotated refresh token
            $this->store->revokeAllFor((int) $row['client'], (int) $row['user_id']);
        }

        return $this->store->isRevoked(TokenStore::TYPE_REFRESH, $tokenId);
    }
}
