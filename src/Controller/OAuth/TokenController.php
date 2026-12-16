<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Controller\OAuth;

use League\OAuth2\Server\Exception\OAuthServerException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\OAuthRateLimiter;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\OAuthServerFactory;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\OAuthUrls;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Psr7Bridge;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository\ClientRepository;

/**
 * Token endpoint: authorization_code (with PKCE) and refresh_token grants.
 */
final class TokenController
{
    public function __construct(
        private readonly OAuthUrls $urls,
        private readonly OAuthServerFactory $serverFactory,
        private readonly OAuthRateLimiter $rateLimiter,
        private readonly ClientRepository $clientRepository,
        private readonly LoggerInterface|null $logger = null,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if (!$this->urls->isEnabled()) {
            return new JsonResponse(['error' => 'not_found'], 404);
        }

        if ('OPTIONS' === $request->getMethod()) {
            return Cors::preflight(new Response('', 204));
        }

        if ($limited = $this->rateLimiter->check('token', $request)) {
            return Cors::allow($limited);
        }

        $resource = $request->request->get('resource');

        if (\is_string($resource) && !$this->urls->isOwnResource($resource)) {
            return Cors::allow(new JsonResponse(['error' => 'invalid_target', 'error_description' => 'The resource parameter does not name this MCP server.'], 400));
        }

        $this->clientRepository->useCachedOnly();

        try {
            $psrResponse = $this->serverFactory->createAuthorizationServer()->respondToAccessTokenRequest(Psr7Bridge::toPsrRequest($request), Psr7Bridge::newPsrResponse());
        } catch (OAuthServerException $e) {
            $psrResponse = $e->generateHttpResponse(Psr7Bridge::newPsrResponse());
        } catch (\Throwable $e) {
            $this->logger?->error('OAuth token request failed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);
            $psrResponse = OAuthServerException::serverError('The token could not be issued.')->generateHttpResponse(Psr7Bridge::newPsrResponse());
        }

        $response = Psr7Bridge::toResponse($psrResponse);
        $response->headers->set('Cache-Control', 'no-store');

        return Cors::allow($response);
    }
}
