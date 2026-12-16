<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Security;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException as SymfonyAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;
use ThDsgn\ContaoMcpBundle\Activity\ActivityLogger;
use ThDsgn\ContaoMcpBundle\Auth\AuthenticationException;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\OAuthUrls;
use ThDsgn\ContaoMcpBundle\Auth\RequestAuthenticator;
use ThDsgn\ContaoMcpBundle\Config\AuthMode;
use ThDsgn\ContaoMcpBundle\Config\ConfigRepository;

/**
 * Authenticator of the stateless "contao_mcp" firewall.
 */
final class McpAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public const AUTH_ATTRIBUTE = '_contao_mcp_auth';
    private const ERROR_ATTRIBUTE = '_contao_mcp_auth_error';

    public function __construct(
        private readonly RequestAuthenticator $requestAuthenticator,
        private readonly ConfigRepository $configRepository,
        private readonly LoggerInterface|null $logger = null,
        private readonly ActivityLogger|null $activityLogger = null,
        private readonly OAuthUrls|null $oauthUrls = null,
    ) {
    }

    /**
     * Unconfigured endpoints, CORS preflights and wrong methods are answered by the
     * controller, without authentication.
     */
    public function supports(Request $request): bool
    {
        return 'POST' === $request->getMethod() && $this->configRepository->get()->configured;
    }

    public function authenticate(Request $request): Passport
    {
        try {
            $result = $this->requestAuthenticator->authenticate($request, $this->configRepository->get());
        } catch (AuthenticationException $e) {
            $request->attributes->set(self::ERROR_ATTRIBUTE, $e);

            throw new SymfonyAuthenticationException($e->getMessage(), 0, $e);
        }

        $request->attributes->set(self::AUTH_ATTRIBUTE, $result);
        $user = $result->user;

        return new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), static fn () => $user));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response|null
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, SymfonyAuthenticationException $exception): Response
    {
        $error = $request->attributes->get(self::ERROR_ATTRIBUTE);

        if (!$error instanceof AuthenticationException) {
            // E.g. the user checker rejected a disabled account
            $error = new AuthenticationException('The user account is not available.');
        }

        $this->logger?->info('MCP authentication failed: {reason}', ['reason' => $error->getMessage()]);

        // Requests without credentials are part of the normal OAuth discovery and are
        // not login attempts (except in mode "none")
        if ($request->headers->has('Authorization') || AuthMode::None === $this->configRepository->get()->authMode) {
            $this->activityLogger?->logAuthFailure($error->errorCode, $request->getClientIp());
        }

        $response = new JsonResponse(['error' => $error->errorCode, 'message' => $error->getMessage()], $error->statusCode);
        $response->headers->set('Cache-Control', 'no-store');

        if (401 === $error->statusCode) {
            // RFC 6750, 3.1: no error code when the request carried no credentials
            $response->headers->set('WWW-Authenticate', $this->challenge($request->headers->has('Authorization') ? $error->errorCode : null));
        }

        return $response;
    }

    public function start(Request $request, SymfonyAuthenticationException|null $authException = null): Response
    {
        $response = new JsonResponse(['error' => 'invalid_request', 'message' => 'Missing bearer token.'], 401);
        $response->headers->set('WWW-Authenticate', $this->challenge(null));

        return $response;
    }

    /**
     * RFC 6750 challenge; with OAuth enabled it points to the protected resource
     * metadata (RFC 9728), which is how MCP clients find the login.
     */
    public function challenge(string|null $errorCode): string
    {
        $challenge = 'Bearer realm="mcp"';

        if ($this->oauthUrls?->isEnabled()) {
            $challenge .= \sprintf(', resource_metadata="%s"', $this->oauthUrls->getProtectedResourceMetadataUrl());
        }

        if (null !== $errorCode) {
            $challenge .= \sprintf(', error="%s"', $errorCode);
        }

        return $challenge;
    }
}
