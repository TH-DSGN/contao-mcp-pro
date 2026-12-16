<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcherInterface;
use ThDsgn\ContaoMcpBundle\Routing\McpRouteLoader;

/**
 * Matches requests to the MCP endpoint for the "contao_mcp" firewall. The
 * firewall runs after routing, so the route name is already known; this keeps the
 * configurable endpoint path out of the security configuration.
 */
final class McpRequestMatcher implements RequestMatcherInterface
{
    public function matches(Request $request): bool
    {
        return McpRouteLoader::ROUTE_ENDPOINT === $request->attributes->get('_route');
    }
}
