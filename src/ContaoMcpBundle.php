<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use ThDsgn\ContaoMcpBundle\DependencyInjection\Compiler\McpAccessDecisionStrategyPass;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class ContaoMcpBundle extends AbstractBundle
{
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new McpAccessDecisionStrategyPass());
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/services.yaml');
        $container->import('../config/license.yaml');

        $builder
            ->registerForAutoconfiguration(ToolInterface::class)
            ->addTag(ToolInterface::SERVICE_TAG)
        ;
    }
}
