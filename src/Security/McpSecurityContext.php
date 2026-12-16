<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Security;

use Contao\BackendUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use ThDsgn\ContaoMcpBundle\Routing\McpRouteLoader;

/**
 * Runs code as a back end user outside of an HTTP request (console commands).
 *
 * Contao only applies its access decision strategy when the main request belongs
 * to a Contao firewall. A synthetic request for the MCP endpoint is pushed so
 * that the voters decide exactly as they do over HTTP.
 */
class McpSecurityContext
{
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly TokenStorageInterface $tokenStorage,
    ) {
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function runAs(BackendUser $user, callable $callback): mixed
    {
        $request = Request::create('/mcp', 'POST');
        $request->attributes->set('_route', McpRouteLoader::ROUTE_ENDPOINT);

        $previous = $this->tokenStorage->getToken();

        $this->requestStack->push($request);
        $this->tokenStorage->setToken(new UsernamePasswordToken($user, 'contao_mcp', $user->getRoles()));

        try {
            return $callback();
        } finally {
            $this->tokenStorage->setToken($previous);
            $this->requestStack->pop();
        }
    }
}
