<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Security;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\Strategy\AccessDecisionStrategyInterface;
use ThDsgn\ContaoMcpBundle\Routing\McpRouteLoader;

/**
 * Contao only uses its priority strategy for requests of the contao_backend and
 * contao_frontend firewalls (ContaoStrategy). The MCP endpoint has its own
 * stateless firewall, which Symfony gives no context, so this wrapper applies the
 * same priority strategy to MCP requests. Everything else is passed to Contao's
 * strategy unchanged.
 */
final class McpAccessDecisionStrategy implements AccessDecisionStrategyInterface, \Stringable
{
    public function __construct(
        private readonly AccessDecisionStrategyInterface $inner,
        private readonly AccessDecisionStrategyInterface $contaoStrategy,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function __toString(): string
    {
        $strategy = $this->isMcpContext() ? $this->contaoStrategy : $this->inner;

        return $strategy instanceof \Stringable ? (string) $strategy : get_debug_type($strategy);
    }

    /**
     * The second argument (AccessDecision, Symfony 7.3+) is passed through exactly as
     * received, so the call works on Symfony 6.4 to 8.
     */
    public function decide(\Traversable $results, mixed $accessDecision = null): bool
    {
        $strategy = $this->isMcpContext() ? $this->contaoStrategy : $this->inner;

        return $strategy->decide(...\func_get_args());
    }

    private function isMcpContext(): bool
    {
        return McpRouteLoader::ROUTE_ENDPOINT === $this->requestStack->getMainRequest()?->attributes->get('_route');
    }
}
