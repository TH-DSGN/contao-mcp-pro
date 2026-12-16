<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth;

use Contao\BackendUser;
use Contao\CoreBundle\Security\User\ContaoUserProvider;
use Doctrine\DBAL\Connection;
use League\OAuth2\Server\Exception\OAuthServerException;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AccountStatusException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\OAuthServerFactory;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Psr7Bridge;
use ThDsgn\ContaoMcpBundle\Config\AuthMode;
use ThDsgn\ContaoMcpBundle\Config\McpConfig;

/**
 * Resolves the Authorization header of an MCP request to a Contao back end user.
 */
class RequestAuthenticator
{
    public function __construct(
        private readonly ApiTokenManager $tokenManager,
        private readonly ContaoUserProvider $userProvider,
        private readonly UserCheckerInterface $userChecker,
        private readonly Connection $connection,
        private readonly OAuthServerFactory|null $oauthServerFactory = null,
    ) {
    }

    /**
     * @throws AuthenticationException
     */
    public function authenticate(Request $request, McpConfig $config): AuthResult
    {
        if (AuthMode::None === $config->authMode) {
            return $this->authenticateWithoutCredentials($request, $config);
        }

        $header = (string) $request->headers->get('Authorization', '');

        if (1 !== preg_match('/^Bearer\s+(\S+)$/i', $header, $matches)) {
            throw new AuthenticationException('Missing bearer token.', errorCode: 'invalid_request');
        }

        if (!str_starts_with($matches[1], ApiTokenManager::PREFIX)) {
            if (AuthMode::OAuth !== $config->authMode) {
                throw new AuthenticationException('The token is invalid, expired or revoked.');
            }

            return $this->authenticateOAuth($request);
        }

        $token = $this->tokenManager->verify($matches[1]);

        if (null === $token) {
            throw new AuthenticationException('The token is invalid, expired or revoked.');
        }

        return new AuthResult($this->loadUser($token->userId), 'api_token', $token->name);
    }

    /**
     * OAuth access tokens are JWTs signed by this server; revocation is checked in
     * the database (AccessTokenRepository).
     */
    private function authenticateOAuth(Request $request): AuthResult
    {
        if (null === $this->oauthServerFactory) {
            throw new AuthenticationException('The token is invalid, expired or revoked.');
        }

        try {
            $validated = $this->oauthServerFactory->createResourceServer()->validateAuthenticatedRequest(Psr7Bridge::toPsrRequest($request));
        } catch (OAuthServerException) {
            throw new AuthenticationException('The token is invalid, expired or revoked.');
        }

        $userId = (int) $validated->getAttribute('oauth_user_id');
        $clientId = (string) $validated->getAttribute('oauth_client_id');
        $clientName = $this->connection->fetchOne('SELECT name FROM tl_mcp_oauth_client WHERE client_id = ?', [$clientId]);

        if ($userId < 1 || !\is_string($clientName)) {
            throw new AuthenticationException('The token is invalid, expired or revoked.');
        }

        $user = $this->loadUser($userId);

        // At most once per minute
        $this->connection->executeStatement('UPDATE tl_mcp_oauth_client SET last_used_at = ? WHERE client_id = ? AND last_used_at < ?', [time(), $clientId, time() - 60]);

        return new AuthResult($user, 'oauth', $clientName);
    }

    private function authenticateWithoutCredentials(Request $request, McpConfig $config): AuthResult
    {
        $ip = (string) $request->getClientIp();

        // A local reverse proxy (e.g. nginx in front of Apache on Plesk) makes every
        // request look like loopback, so forwarded requests never count.
        $forwarded = $request->headers->has('X-Forwarded-For') || $request->headers->has('Forwarded') || $request->headers->has('X-Real-IP');

        if (null === $config->noneModeUser || $forwarded || !IpUtils::checkIp($ip, ['127.0.0.0/8', '::1'])) {
            throw new AuthenticationException('Authentication mode "none" only accepts loopback requests.', 403, 'forbidden');
        }

        return new AuthResult($this->loadUserByUsername($config->noneModeUser), 'none');
    }

    private function loadUser(int $userId): BackendUser
    {
        $username = $this->connection->fetchOne('SELECT username FROM tl_user WHERE id = ?', [$userId]);

        if (!\is_string($username) || '' === $username) {
            throw new AuthenticationException('The token is invalid, expired or revoked.');
        }

        return $this->loadUserByUsername($username);
    }

    private function loadUserByUsername(string $username): BackendUser
    {
        try {
            $user = $this->userProvider->loadUserByIdentifier($username);
            $this->userChecker->checkPreAuth($user);
        } catch (AccountStatusException|UserNotFoundException) {
            throw new AuthenticationException('The user account is not available.');
        }

        if (!$user instanceof BackendUser) {
            throw new AuthenticationException('The user account is not available.');
        }

        return $user;
    }
}
