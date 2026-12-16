<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Routing;

use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Config\Resource\FileExistenceResource;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use ThDsgn\ContaoMcpBundle\Config\ConfigRepository;
use ThDsgn\ContaoMcpBundle\Controller\HealthzController;
use ThDsgn\ContaoMcpBundle\Controller\McpController;
use ThDsgn\ContaoMcpBundle\Controller\OAuth\AuthorizeController;
use ThDsgn\ContaoMcpBundle\Controller\OAuth\MetadataController;
use ThDsgn\ContaoMcpBundle\Controller\OAuth\RegistrationController;
use ThDsgn\ContaoMcpBundle\Controller\OAuth\TokenController;

/**
 * Builds the endpoint routes from the configured path. Changing the path requires
 * a cache clear in the prod environment.
 */
final class McpRouteLoader extends Loader
{
    public const ROUTE_ENDPOINT = 'contao_mcp_endpoint';
    public const ROUTE_HEALTHZ = 'contao_mcp_healthz';

    public const ROUTE_OAUTH_AUTHORIZE = 'contao_mcp_oauth_authorize';

    private bool $loaded = false;

    public function __construct(
        private readonly ConfigRepository $configRepository,
        private readonly string $backendRoutePrefix = '/contao',
    ) {
        parent::__construct();
    }

    public function load(mixed $resource, string|null $type = null): RouteCollection
    {
        if ($this->loaded) {
            throw new \RuntimeException('The contao_mcp routes have already been loaded.');
        }

        $this->loaded = true;
        $path = $this->configRepository->get()->path;

        $collection = new RouteCollection();
        $collection->add(self::ROUTE_ENDPOINT, new Route($path, ['_controller' => McpController::class]));
        $collection->add(self::ROUTE_HEALTHZ, new Route($path.'/healthz', ['_controller' => HealthzController::class], methods: ['GET', 'HEAD']));

        // OAuth 2.1. The controllers answer 404 unless auth mode "oauth" is active.
        $suffix = ['suffix' => '(?:/[A-Za-z0-9._/-]*)?'];

        $collection->add('contao_mcp_oauth_protected_resource', new Route('/.well-known/oauth-protected-resource{suffix}', ['_controller' => MetadataController::class.'::protectedResource', 'suffix' => ''], $suffix, methods: ['GET', 'HEAD']));
        $collection->add('contao_mcp_oauth_server_metadata', new Route('/.well-known/oauth-authorization-server{suffix}', ['_controller' => MetadataController::class.'::authorizationServer', 'suffix' => ''], $suffix, methods: ['GET', 'HEAD']));
        $collection->add('contao_mcp_oauth_openid_configuration', new Route('/.well-known/openid-configuration', ['_controller' => MetadataController::class.'::authorizationServer'], methods: ['GET', 'HEAD']));
        $collection->add('contao_mcp_oauth_token', new Route($path.'/oauth/token', ['_controller' => TokenController::class], methods: ['POST', 'OPTIONS']));
        $collection->add('contao_mcp_oauth_register', new Route($path.'/oauth/register', ['_controller' => RegistrationController::class], methods: ['POST', 'OPTIONS']));

        // Back end scope: the Contao back end firewall handles the login
        $collection->add(self::ROUTE_OAUTH_AUTHORIZE, new Route(rtrim($this->backendRoutePrefix, '/').'/mcp/authorize', ['_controller' => AuthorizeController::class, '_scope' => 'backend', '_store_referrer' => false], methods: ['GET', 'POST']));

        $file = $this->configRepository->getFile();
        $collection->addResource(is_file($file) ? new FileResource($file) : new FileExistenceResource($file));

        return $collection;
    }

    public function supports(mixed $resource, string|null $type = null): bool
    {
        return 'contao_mcp' === $type;
    }
}
