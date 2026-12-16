<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth;

use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\CryptKey;
use League\OAuth2\Server\Grant\AuthCodeGrant;
use League\OAuth2\Server\Grant\RefreshTokenGrant;
use League\OAuth2\Server\ResourceServer;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository\AccessTokenRepository;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository\AuthCodeRepository;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository\ClientRepository;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository\RefreshTokenRepository;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository\ScopeRepository;

/**
 * Authorization code flow with PKCE and rotating refresh tokens.
 */
class OAuthServerFactory
{
    public const ACCESS_TOKEN_TTL = 'PT1H';

    public const REFRESH_TOKEN_TTL = 'P30D';

    public const AUTH_CODE_TTL = 'PT10M';

    public function __construct(
        private readonly OAuthKeyStore $keyStore,
        private readonly ClientRepository $clientRepository,
        private readonly AccessTokenRepository $accessTokenRepository,
        private readonly AuthCodeRepository $authCodeRepository,
        private readonly RefreshTokenRepository $refreshTokenRepository,
        private readonly ScopeRepository $scopeRepository,
    ) {
    }

    public function createAuthorizationServer(): AuthorizationServer
    {
        $server = new AuthorizationServer(
            $this->clientRepository,
            $this->accessTokenRepository,
            $this->scopeRepository,
            new CryptKey($this->keyStore->getPrivateKey(), null, false),
            $this->keyStore->getEncryptionKey(),
        );

        $server->setDefaultScope('mcp');

        $accessTokenTtl = new \DateInterval(self::ACCESS_TOKEN_TTL);

        $authCodeGrant = new AuthCodeGrant($this->authCodeRepository, $this->refreshTokenRepository, new \DateInterval(self::AUTH_CODE_TTL));
        $authCodeGrant->setRefreshTokenTTL(new \DateInterval(self::REFRESH_TOKEN_TTL));

        $server->enableGrantType($authCodeGrant, $accessTokenTtl);

        $refreshGrant = new RefreshTokenGrant($this->refreshTokenRepository);
        $refreshGrant->setRefreshTokenTTL(new \DateInterval(self::REFRESH_TOKEN_TTL));
        $refreshGrant->revokeRefreshTokens(true);

        $server->enableGrantType($refreshGrant, $accessTokenTtl);

        return $server;
    }

    public function createResourceServer(): ResourceServer
    {
        return new ResourceServer($this->accessTokenRepository, new CryptKey($this->keyStore->getPublicKey(), null, false));
    }
}
