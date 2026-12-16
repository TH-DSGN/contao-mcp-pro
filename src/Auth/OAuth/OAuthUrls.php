<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth;

use ThDsgn\ContaoMcpBundle\Config\AuthMode;
use ThDsgn\ContaoMcpBundle\Config\ConfigRepository;

/**
 * Public URLs of the authorization server. They are always built from the configured
 * backend_url, never from the request (reverse proxies, host header injection).
 */
class OAuthUrls
{
    public function __construct(
        private readonly ConfigRepository $configRepository,
        private readonly string $backendRoutePrefix = '/contao',
    ) {
    }

    /**
     * OAuth is offered in auth mode "oauth" with a configured backend URL.
     */
    public function isEnabled(): bool
    {
        $config = $this->configRepository->get();

        return $config->configured && AuthMode::OAuth === $config->authMode && null !== $config->backendUrl;
    }

    public function getIssuer(): string
    {
        return rtrim((string) $this->configRepository->get()->backendUrl, '/');
    }

    public function getResource(): string
    {
        return $this->getIssuer().$this->configRepository->get()->path;
    }

    public function getAuthorizationEndpoint(): string
    {
        return $this->getIssuer().rtrim($this->backendRoutePrefix, '/').'/mcp/authorize';
    }

    public function getTokenEndpoint(): string
    {
        return $this->getResource().'/oauth/token';
    }

    public function getRegistrationEndpoint(): string
    {
        return $this->getResource().'/oauth/register';
    }

    public function getProtectedResourceMetadataUrl(): string
    {
        return $this->getIssuer().'/.well-known/oauth-protected-resource'.$this->configRepository->get()->path;
    }

    /**
     * RFC 8707: the resource indicator has to name this MCP endpoint.
     */
    public function isOwnResource(string $resource): bool
    {
        return rtrim($resource, '/') === $this->getResource();
    }
}
