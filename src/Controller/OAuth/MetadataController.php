<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Controller\OAuth;

use Symfony\Component\HttpFoundation\JsonResponse;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Entity\ScopeEntity;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\OAuthUrls;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\RegistrationWindow;
use ThDsgn\ContaoMcpBundle\Config\ConfigRepository;

/**
 * OAuth discovery: protected resource metadata (RFC 9728) and authorization
 * server metadata (RFC 8414), each also with the endpoint path as suffix.
 */
final class MetadataController
{
    public function __construct(
        private readonly OAuthUrls $urls,
        private readonly RegistrationWindow $registrationWindow,
        private readonly ConfigRepository $configRepository,
    ) {
    }

    public function protectedResource(string $suffix = ''): JsonResponse
    {
        if (!$this->isAvailable($suffix)) {
            return $this->notFound();
        }

        return $this->json([
            'resource' => $this->urls->getResource(),
            'authorization_servers' => [$this->urls->getIssuer()],
            'scopes_supported' => [ScopeEntity::MCP],
            'bearer_methods_supported' => ['header'],
            'resource_name' => 'Contao MCP',
        ]);
    }

    public function authorizationServer(string $suffix = ''): JsonResponse
    {
        if (!$this->isAvailable($suffix)) {
            return $this->notFound();
        }

        $metadata = [
            'issuer' => $this->urls->getIssuer(),
            'authorization_endpoint' => $this->urls->getAuthorizationEndpoint(),
            'token_endpoint' => $this->urls->getTokenEndpoint(),
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported' => [ScopeEntity::MCP],
            'client_id_metadata_document_supported' => true,
        ];

        // Only advertised while registration is possible, so that clients prefer client
        // ID metadata documents.
        if ($this->registrationWindow->isOpen()) {
            $metadata['registration_endpoint'] = $this->urls->getRegistrationEndpoint();
        }

        return $this->json($metadata);
    }

    private function isAvailable(string $suffix): bool
    {
        return $this->urls->isEnabled() && \in_array($suffix, ['', '/', $this->configRepository->get()->path], true);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function json(array $data): JsonResponse
    {
        $response = new JsonResponse($data);
        $response->setEncodingOptions(JSON_UNESCAPED_SLASHES);
        $response->headers->set('Access-Control-Allow-Origin', '*');
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function notFound(): JsonResponse
    {
        return new JsonResponse(['error' => 'not_found'], 404);
    }
}
