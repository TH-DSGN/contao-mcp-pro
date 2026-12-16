<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Controller\OAuth;

use Contao\BackendUser;
use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Contracts\Translation\TranslatorInterface;
use ThDsgn\ContaoMcpBundle\Activity\ActivityLogger;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Entity\ClientEntity;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Entity\UserEntity;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\OAuthRateLimiter;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\OAuthServerFactory;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\OAuthUrls;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Psr7Bridge;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository\ClientRepository;
use ThDsgn\ContaoMcpBundle\Security\McpAccessChecker;
use Twig\Environment;

/**
 * Authorization endpoint. Runs in the Contao back end firewall: the user logs in
 * with the normal back end login and then approves or denies the client on a
 * consent page.
 */
final class AuthorizeController
{
    public function __construct(
        private readonly OAuthUrls $urls,
        private readonly OAuthServerFactory $serverFactory,
        private readonly OAuthRateLimiter $rateLimiter,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly McpAccessChecker $accessChecker,
        private readonly ContaoCsrfTokenManager $csrfTokenManager,
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
        private readonly string $csrfTokenName,
        private readonly LoggerInterface|null $logger = null,
        private readonly ActivityLogger|null $activityLogger = null,
        private readonly Security|null $security = null,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if (!$this->urls->isEnabled()) {
            return $this->errorPage('mcp_oauth_disabled', 404);
        }

        if (null !== $this->rateLimiter->check('authorize', $request)) {
            return $this->errorPage('mcp_oauth_rate_limited', 429);
        }

        $user = $this->tokenStorage->getToken()?->getUser();

        if (!$user instanceof BackendUser) {
            return $this->errorPage('mcp_oauth_login_required', 401);
        }

        // "Other user": log out and come back through the back end login to this
        // request, which is validated again then
        if ('POST' === $request->getMethod() && 'switch_user' === $request->request->get('decision')) {
            return $this->switchUser($request);
        }

        if ('S256' !== $request->query->get('code_challenge_method') || '' === (string) $request->query->get('code_challenge')) {
            return $this->errorPage('mcp_oauth_pkce_required', 400);
        }

        $resource = $request->query->get('resource');

        if (null !== $resource && !$this->urls->isOwnResource((string) $resource)) {
            return $this->errorPage('mcp_oauth_invalid_resource', 400);
        }

        $server = $this->serverFactory->createAuthorizationServer();

        try {
            $authRequest = $server->validateAuthorizationRequest(Psr7Bridge::toPsrRequest($request));
        } catch (OAuthServerException $e) {
            // Without a verified redirect URI the error can only be shown here
            if (null === $e->getRedirectUri()) {
                return $this->errorPage('invalid_client' === $e->getErrorType() ? 'mcp_oauth_unknown_client' : 'mcp_oauth_invalid_request', 400);
            }

            return Psr7Bridge::toResponse($e->generateHttpResponse(Psr7Bridge::newPsrResponse()));
        }

        $client = $authRequest->getClient();

        if (!$client instanceof ClientEntity) {
            return $this->errorPage('mcp_oauth_unknown_client', 400);
        }

        if (!$this->accessChecker->hasAccess($user)) {
            $this->activityLogger?->logAccessDenied($user, 'oauth', $client->getName());

            return $this->errorPage('mcp_oauth_no_access', 403);
        }

        if ('POST' !== $request->getMethod()) {
            return $this->consentPage($request, $authRequest, $client, $user);
        }

        // Contao checks the request token for back end routes; checked again here so the
        // consent can never be given without it.
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken($this->csrfTokenName, (string) $request->request->get('REQUEST_TOKEN')))) {
            return $this->errorPage('mcp_oauth_invalid_request', 400);
        }

        $userId = (int) $user->id;

        if ($userId < 1) {
            return $this->errorPage('mcp_oauth_login_required', 401);
        }

        $authRequest->setUser(new UserEntity($userId));
        $authRequest->setAuthorizationApproved('approve' === $request->request->get('decision'));

        try {
            $response = Psr7Bridge::toResponse($server->completeAuthorizationRequest($authRequest, Psr7Bridge::newPsrResponse()));
        } catch (OAuthServerException $e) {
            $response = Psr7Bridge::toResponse($e->generateHttpResponse(Psr7Bridge::newPsrResponse()));
        } catch (\Throwable $e) {
            $this->logger?->error('OAuth authorization failed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return $this->errorPage('mcp_oauth_server_error', 500);
        }

        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function consentPage(Request $request, AuthorizationRequestInterface $authRequest, ClientEntity $client, BackendUser $user): Response
    {
        $redirectUri = $authRequest->getRedirectUri() ?? '';
        $clientHost = ClientRepository::TYPE_CIMD === $client->type ? (string) parse_url($client->getIdentifier(), PHP_URL_HOST) : null;

        $response = new Response($this->twig->render('@ContaoMcp/oauth/authorize.html.twig', [
            'client_name' => $client->getName(),
            'client_host' => $clientHost,
            'redirect_host' => (string) parse_url($redirectUri, PHP_URL_HOST),
            'user_name' => (string) $user->name,
            'username' => $user->getUserIdentifier(),
            'action' => $request->getRequestUri(),
            'request_token' => $this->csrfTokenManager->getDefaultTokenValue(),
            'issuer_host' => (string) parse_url($this->urls->getIssuer(), PHP_URL_HOST),
            'language' => (string) $user->language,
        ]));

        return $this->secure($response);
    }

    private function switchUser(Request $request): Response
    {
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken($this->csrfTokenName, (string) $request->request->get('REQUEST_TOKEN')))) {
            return $this->errorPage('mcp_oauth_invalid_request', 400);
        }

        if (null === $this->security) {
            return $this->errorPage('mcp_oauth_server_error', 500);
        }

        $logout = $this->security->logout(false);

        // GET with the original query: the back end firewall sends the browser to the
        // login form and back here afterwards
        $response = new RedirectResponse($request->getSchemeAndHttpHost().$request->getRequestUri());

        // Keep what the logout listeners did to the browser (cleared cookies)
        foreach ($logout?->headers->getCookies() ?? [] as $cookie) {
            $response->headers->setCookie($cookie);
        }

        if (null !== $logout && $logout->headers->has('Clear-Site-Data')) {
            $response->headers->set('Clear-Site-Data', $logout->headers->get('Clear-Site-Data'));
        }

        return $this->secure($response);
    }

    private function errorPage(string $message, int $status): Response
    {
        $response = new Response(
            $this->twig->render('@ContaoMcp/oauth/error.html.twig', [
                'message' => $this->translator->trans('MSC.'.$message, [], 'contao_default'),
            ]),
            $status,
        );

        return $this->secure($response);
    }

    private function secure(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; form-action 'self' https: http://localhost:* http://127.0.0.1:*; frame-ancestors 'none'");
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
