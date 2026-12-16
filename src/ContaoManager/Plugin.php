<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\ContaoManager;

use Contao\CoreBundle\ContaoCoreBundle;
use Contao\ManagerPlugin\Bundle\BundlePluginInterface;
use Contao\ManagerPlugin\Bundle\Config\BundleConfig;
use Contao\ManagerPlugin\Bundle\Parser\ParserInterface;
use Contao\ManagerPlugin\Config\ExtensionPluginInterface;
use Contao\ManagerPlugin\Routing\RoutingPluginInterface;
use Symfony\Component\Config\Loader\LoaderResolverInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\RouteCollection;
use ThDsgn\ContaoMcpBundle\ContaoMcpBundle;
use ThDsgn\ContaoMcpBundle\Security\McpAuthenticator;
use ThDsgn\ContaoMcpBundle\Security\McpRequestMatcher;

final class Plugin implements BundlePluginInterface, RoutingPluginInterface, ExtensionPluginInterface
{
    public function getBundles(ParserInterface $parser): array
    {
        return [
            BundleConfig::create(ContaoMcpBundle::class)->setLoadAfter([ContaoCoreBundle::class]),
        ];
    }

    public function getRouteCollection(LoaderResolverInterface $resolver, KernelInterface $kernel): RouteCollection|null
    {
        $loader = $resolver->resolve(__DIR__.'/../../config/routes.yaml');

        if (false === $loader) {
            return null;
        }

        return $loader->load(__DIR__.'/../../config/routes.yaml');
    }

    /**
     * Adds the stateless "contao_mcp" firewall in front of Contao's firewalls.
     * Symfony only accepts new firewalls in the first configuration that defines
     * firewalls, so the firewall is added there. Contao's access decision strategy is
     * applied by McpAccessDecisionStrategy.
     *
     * @param array<int, array<string, mixed>> $extensionConfigs
     *
     * @return array<int, array<string, mixed>>
     */
    public function getExtensionConfig($extensionName, array $extensionConfigs, ContainerBuilder $container): array
    {
        if ('security' !== $extensionName) {
            return $extensionConfigs;
        }

        foreach ($extensionConfigs as $index => $config) {
            if (!isset($config['firewalls']) || !\is_array($config['firewalls'])) {
                continue;
            }

            if (!isset($config['firewalls']['contao_mcp'])) {
                $extensionConfigs[$index]['firewalls'] = ['contao_mcp' => self::getFirewallConfig()] + $config['firewalls'];
            }

            break;
        }

        return $extensionConfigs;
    }

    /**
     * @return array<string, mixed>
     */
    public static function getFirewallConfig(): array
    {
        return [
            'request_matcher' => McpRequestMatcher::class,
            'stateless' => true,
            'provider' => 'contao.security.backend_user_provider',
            'user_checker' => 'contao.security.user_checker',
            'custom_authenticators' => [McpAuthenticator::class],
            'entry_point' => McpAuthenticator::class,
        ];
    }
}
