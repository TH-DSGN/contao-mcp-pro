<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Controller\OAuth;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\ClientMetadata;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\OAuthRateLimiter;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\OAuthUrls;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\RegistrationWindow;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository\ClientRepository;

/**
 * Dynamic client registration (RFC 7591), only while an administrator has opened
 * the registration window.
 */
final class RegistrationController
{
    private const MAX_BODY = 16384;

    public function __construct(
        private readonly OAuthUrls $urls,
        private readonly RegistrationWindow $registrationWindow,
        private readonly ClientRepository $clientRepository,
        private readonly OAuthRateLimiter $rateLimiter,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if (!$this->urls->isEnabled()) {
            return new JsonResponse(['error' => 'not_found'], 404);
        }

        if ('OPTIONS' === $request->getMethod()) {
            return Cors::preflight(new Response('', 204));
        }

        if ($limited = $this->rateLimiter->check('register', $request)) {
            return Cors::allow($limited);
        }

        if (!$this->registrationWindow->isOpen()) {
            return $this->error(403, 'registration_closed', 'Client registration is closed. Use a client ID metadata document, or ask an administrator to open the registration window in the Contao back end.');
        }

        $body = $request->getContent();

        if (\strlen($body) > self::MAX_BODY) {
            return $this->error(400, 'invalid_client_metadata', 'The request is too large.');
        }

        try {
            $data = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }

        if (!\is_array($data)) {
            return $this->error(400, 'invalid_client_metadata', 'The request body must be a JSON object.');
        }

        try {
            $metadata = ClientMetadata::fromArray($data, 'MCP client', false);
        } catch (\InvalidArgumentException $e) {
            return $this->error(400, str_contains($e->getMessage(), 'redirect') ? 'invalid_redirect_uri' : 'invalid_client_metadata', $e->getMessage());
        }

        $client = $this->clientRepository->register($metadata);

        $response = new JsonResponse(
            [
                'client_id' => $client->getIdentifier(),
                'client_id_issued_at' => time(),
                'client_name' => $client->getName(),
                'redirect_uris' => $metadata->redirectUris,
                'grant_types' => ['authorization_code', 'refresh_token'],
                'response_types' => ['code'],
                'token_endpoint_auth_method' => 'none',
            ],
            201,
        );

        $response->headers->set('Cache-Control', 'no-store');

        return Cors::allow($response);
    }

    private function error(int $status, string $code, string $description): Response
    {
        $response = new JsonResponse(['error' => $code, 'error_description' => $description], $status);
        $response->headers->set('Cache-Control', 'no-store');

        return Cors::allow($response);
    }
}
