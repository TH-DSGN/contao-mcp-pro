<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Controller;

use Contao\BackendUser;
use Contao\CoreBundle\Framework\ContaoFramework;
use Mcp\Server\Server;
use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use ThDsgn\ContaoMcpBundle\Activity\ActivityLogger;
use ThDsgn\ContaoMcpBundle\Auth\AuthResult;
use ThDsgn\ContaoMcpBundle\Config\ConfigRepository;
use ThDsgn\ContaoMcpBundle\Security\McpAccessChecker;
use ThDsgn\ContaoMcpBundle\Security\McpAuthenticator;
use ThDsgn\ContaoMcpBundle\Server\ServerFactory;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

/**
 * The MCP endpoint: Streamable HTTP with JSON responses, no SSE stream.
 */
final class McpController
{
    public function __construct(
        private readonly ConfigRepository $configRepository,
        private readonly McpAccessChecker $accessChecker,
        private readonly ServerFactory $serverFactory,
        private readonly ContaoFramework $framework,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly LoggerInterface|null $logger = null,
        private readonly ActivityLogger|null $activityLogger = null,
        private readonly McpAuthenticator|null $authenticator = null,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $config = $this->configRepository->get();

        if (!$config->configured) {
            return $this->error(503, 'not_configured', 'The MCP endpoint is not configured yet. An administrator has to save the MCP configuration once.');
        }

        if (!\in_array($request->getMethod(), ['POST', 'OPTIONS'], true)) {
            $response = $this->error(405, 'method_not_allowed', 'Only POST is supported; this server does not offer an SSE stream.');
            $response->headers->set('Allow', 'POST, OPTIONS');

            return $response;
        }

        $this->framework->initialize();
        $context = null;

        if ('OPTIONS' !== $request->getMethod()) {
            // Authentication happened in the "contao_mcp" firewall (McpAuthenticator).
            $auth = $request->attributes->get(McpAuthenticator::AUTH_ATTRIBUTE);
            $user = $this->tokenStorage->getToken()?->getUser();

            if (!$auth instanceof AuthResult || !$user instanceof BackendUser || $user->getUserIdentifier() !== $auth->user->getUserIdentifier()) {
                $response = $this->error(401, 'invalid_token', 'Authentication required.');
                $response->headers->set('WWW-Authenticate', $this->authenticator?->challenge(null) ?? 'Bearer realm="mcp"');

                return $response;
            }

            if (!$this->accessChecker->hasAccess($user)) {
                $this->activityLogger?->logAccessDenied($user, $auth->method, $auth->clientName);

                return $this->error(403, 'mcp_access_denied', 'This back end user is not allowed to use the MCP server.');
            }

            $context = new ToolContext($user, $auth->method, $auth->clientName);
        }

        // CORS preflights (OPTIONS) are answered by the middleware before any handler runs.
        return $this->handle($request, $config->backendUrl, $context);
    }

    private function handle(Request $request, string|null $backendUrl, ToolContext|null $context): Response
    {
        $psr17 = new Psr17Factory();
        $psrRequest = (new PsrHttpFactory($psr17, $psr17, $psr17, $psr17))->createRequest($request);

        $allowedHost = null !== $backendUrl ? (string) parse_url($backendUrl, PHP_URL_HOST) : $request->getHost();

        $transport = new StreamableHttpTransport(
            $psrRequest,
            $psr17,
            $psr17,
            $this->logger,
            [new CorsMiddleware(), new DnsRebindingProtectionMiddleware([strtolower($allowedHost)])],
        );

        if (null === $context) {
            // Preflight only: a server without tools is enough to answer it.
            $server = Server::builder()->build();
        } else {
            $server = $this->serverFactory->create($this->configRepository->get(), $context);
        }

        /** @var ResponseInterface $psrResponse */
        $psrResponse = $server->run($transport);

        $response = (new HttpFoundationFactory())->createResponse($psrResponse);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function error(int $status, string $code, string $message): JsonResponse
    {
        $response = new JsonResponse(['error' => $code, 'message' => $message], $status);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
