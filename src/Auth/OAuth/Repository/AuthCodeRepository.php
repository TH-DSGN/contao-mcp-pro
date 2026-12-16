<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository;

use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Entity\AuthCodeEntity;

class AuthCodeRepository implements AuthCodeRepositoryInterface
{
    public function __construct(private readonly TokenStore $store)
    {
    }

    public function getNewAuthCode(): AuthCodeEntityInterface
    {
        return new AuthCodeEntity();
    }

    public function persistNewAuthCode(AuthCodeEntityInterface $authCodeEntity): void
    {
        $this->store->persist(TokenStore::TYPE_CODE, $authCodeEntity->getIdentifier(), $authCodeEntity->getClient(), $authCodeEntity->getUserIdentifier(), $authCodeEntity->getExpiryDateTime());
    }

    public function revokeAuthCode(string $codeId): void
    {
        $this->store->revoke(TokenStore::TYPE_CODE, $codeId);
    }

    public function isAuthCodeRevoked(string $codeId): bool
    {
        return $this->store->isRevoked(TokenStore::TYPE_CODE, $codeId);
    }
}
