<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Security\Core\Authorization\Strategy\PriorityStrategy;
use ThDsgn\ContaoMcpBundle\Security\McpAccessDecisionStrategy;

/**
 * Wraps the strategy that Contao's AccessDecisionStrategyPass configured. Runs
 * after it because this bundle is loaded after the core bundle.
 */
final class McpAccessDecisionStrategyPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('security.access.decision_manager')) {
            return;
        }

        $manager = $container->getDefinition('security.access.decision_manager');

        $manager->replaceArgument(
            1,
            new Definition(McpAccessDecisionStrategy::class, [
                $manager->getArgument(1),
                new Definition(PriorityStrategy::class),
                new Reference('request_stack'),
            ]),
        );
    }
}
