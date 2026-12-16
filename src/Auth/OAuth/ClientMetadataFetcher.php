<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use ThDsgn\ContaoMcpBundle\Security\UrlGuard;

/**
 * Fetches client ID metadata documents (CIMD): the client ID is an HTTPS URL
 * whose JSON document describes the client. SSRF protection: HTTPS only, no
 * private or loopback addresses (also after DNS resolution), no redirects, size
 * and time limits.
 */
class ClientMetadataFetcher
{
    public const MAX_BYTES = 65536;

    public const MAX_URL_LENGTH = 255;

    private readonly HttpClientInterface $httpClient;

    public function __construct(
        HttpClientInterface|null $httpClient = null,
        private readonly LoggerInterface|null $logger = null,
    ) {
        $this->httpClient = new NoPrivateNetworkHttpClient($httpClient ?? HttpClient::create());
    }

    public static function isMetadataUrl(string $clientId): bool
    {
        if (!str_starts_with($clientId, 'https://') || \strlen($clientId) > self::MAX_URL_LENGTH || !UrlGuard::isPublicHttpsUrl($clientId)) {
            return false;
        }

        $path = (string) parse_url($clientId, PHP_URL_PATH);

        // The URL must have a path and must not contain dot segments
        return '' !== trim($path, '/') && 1 !== preg_match('#(^|/)\.\.?(/|$)#', $path);
    }

    /**
     * Returns null if the document cannot be fetched or is invalid; the reason goes
     * to the log.
     */
    public function fetch(string $clientId): ClientMetadata|null
    {
        if (!self::isMetadataUrl($clientId)) {
            return null;
        }

        try {
            $response = $this->httpClient->request(
                'GET',
                $clientId,
                [
                    'headers' => ['Accept' => 'application/json'],
                    'timeout' => 5,
                    'max_duration' => 10,
                    'max_redirects' => 0,
                ],
            );

            $body = '';

            foreach ($this->httpClient->stream($response) as $chunk) {
                $body .= $chunk->getContent();

                if (\strlen($body) > self::MAX_BYTES) {
                    $response->cancel();

                    throw new \RuntimeException('The document is too large.');
                }
            }

            if (200 !== $response->getStatusCode()) {
                throw new \RuntimeException(\sprintf('HTTP status %d.', $response->getStatusCode()));
            }

            $data = json_decode($body, true, 16, JSON_THROW_ON_ERROR);

            if (!\is_array($data) || ($data['client_id'] ?? null) !== $clientId) {
                throw new \RuntimeException('The document does not contain the matching client_id.');
            }

            return ClientMetadata::fromArray($data, (string) parse_url($clientId, PHP_URL_HOST));
        } catch (\Throwable $e) {
            $this->logger?->warning('Could not use the OAuth client metadata document {url}: {reason}', ['url' => $clientId, 'reason' => $e->getMessage()]);

            return null;
        }
    }
}
