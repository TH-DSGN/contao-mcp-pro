<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

use Composer\InstalledVersions;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use ThDsgn\ContaoMcpBundle\Server\ServerFactory;

/**
 * Talks to the license server (docs/LICENSE-API.md, section 4). Sends only the
 * documented fields, never content, users or secrets other than the instance
 * secret in the Authorization header of /refresh.
 */
class LicenseClient
{
    public const DEFAULT_BASE_URL = 'https://lizenz.th-dsgn.de/api/license/v1';

    public const ENV_BASE_URL = 'CONTAO_MCP_LICENSE_URL';

    public const TIMEOUT = 5;

    public const TERMS_URL = 'https://th-dsgn.de/agb';

    public const PRIVACY_URL = 'https://th-dsgn.de/datenschutz';

    private readonly HttpClientInterface $httpClient;

    private readonly string $baseUrl;

    public function __construct(HttpClientInterface|null $httpClient = null, string|null $baseUrl = null)
    {
        $this->httpClient = $httpClient ?? HttpClient::create();
        $this->baseUrl = rtrim($baseUrl ?? self::configuredBaseUrl(), '/');
    }

    /**
     * @param array<string, string> $client common fields, see clientFields()
     */
    public function trial(array $client, string $email): LicenseResponse
    {
        return $this->post('/trial', [...$client, 'email' => $email, 'accept_terms' => true]);
    }

    /**
     * @param array<string, string> $client
     */
    public function activate(array $client, string $licenseKey): LicenseResponse
    {
        return $this->post('/activate', [...$client, 'license_key' => $licenseKey]);
    }

    /**
     * @param array<string, string> $client
     */
    public function refresh(array $client, string $licenseId, string $instanceSecret): LicenseResponse
    {
        return $this->post('/refresh', [...$client, 'license_id' => $licenseId], $instanceSecret);
    }

    /**
     * The fields every request carries, and nothing more.
     *
     * @return array<string, string>
     */
    public static function clientFields(string $instanceId, string $domain): array
    {
        return [
            'instance_id' => $instanceId,
            'domain' => $domain,
            'bundle_version' => ServerFactory::getBundleVersion(),
            'contao_version' => self::contaoVersion(),
            'php_version' => PHP_VERSION,
        ];
    }

    /**
     * Scheme and host of the license server, for the shop and portal links.
     */
    public function getWebsiteUrl(): string
    {
        $parts = parse_url($this->baseUrl);

        if (!\is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return 'https://lizenz.th-dsgn.de';
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    public function getCheckoutUrl(string $licenseId): string
    {
        return $this->getWebsiteUrl().'/kaufen?license='.rawurlencode($licenseId);
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Only HTTPS; plain HTTP only for a local test server on a development host.
     */
    public function isBaseUrlAllowed(): bool
    {
        $host = parse_url($this->baseUrl, PHP_URL_HOST);

        if (!\is_string($host) || false === filter_var($this->baseUrl, FILTER_VALIDATE_URL)) {
            return false;
        }

        return str_starts_with($this->baseUrl, 'https://') || (str_starts_with($this->baseUrl, 'http://') && DomainRules::isDevelopmentHost($host));
    }

    public static function configuredBaseUrl(): string
    {
        $value = $_SERVER[self::ENV_BASE_URL] ?? $_ENV[self::ENV_BASE_URL] ?? getenv(self::ENV_BASE_URL);

        return \is_string($value) && '' !== trim($value) ? trim($value) : self::DEFAULT_BASE_URL;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function post(string $path, array $body, string|null $bearer = null): LicenseResponse
    {
        if (!$this->isBaseUrlAllowed()) {
            return new LicenseResponse(0);
        }

        $headers = [
            'Accept' => 'application/json',
            'User-Agent' => 'contao-mcp-pro/'.ServerFactory::getBundleVersion(),
        ];

        if (null !== $bearer) {
            $headers['Authorization'] = 'Bearer '.$bearer;
        }

        try {
            $response = $this->httpClient->request(
                'POST',
                $this->baseUrl.$path,
                [
                    'json' => $body,
                    'headers' => $headers,
                    'timeout' => self::TIMEOUT,
                    'max_duration' => self::TIMEOUT,
                    'max_redirects' => 0,
                ],
            );

            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (ExceptionInterface) {
            return new LicenseResponse(0);
        }

        try {
            $data = '' === $content ? [] : json_decode($content, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }

        if (!\is_array($data)) {
            // A proxy error page or similar: treat like an unreachable server
            return new LicenseResponse($status >= 500 ? $status : 0);
        }

        /*
         * @var array<string, mixed> $data
         */
        return new LicenseResponse($status, $data);
    }

    private static function contaoVersion(): string
    {
        try {
            return InstalledVersions::getPrettyVersion('contao/core-bundle') ?? 'unknown';
        } catch (\OutOfBoundsException) {
            return 'unknown';
        }
    }
}
