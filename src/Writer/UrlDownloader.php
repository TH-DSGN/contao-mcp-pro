<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Writer;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use ThDsgn\ContaoMcpBundle\Security\UrlGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Downloads a file for an upload by URL: HTTPS only, no private or loopback
 * addresses (also after DNS resolution and on redirects), size and time limits.
 */
class UrlDownloader
{
    public const MAX_REDIRECTS = 3;

    private readonly HttpClientInterface $httpClient;

    public function __construct(
        HttpClientInterface|null $httpClient = null,
        private readonly LoggerInterface|null $logger = null,
    ) {
        $this->httpClient = new NoPrivateNetworkHttpClient($httpClient ?? HttpClient::create());
    }

    /**
     * @return array{contents: string, name: string}
     *
     * @throws ToolException
     */
    public function download(string $url, int $maxBytes): array
    {
        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; ++$redirects) {
            if (!UrlGuard::isPublicHttpsUrl($url)) {
                throw new ToolException(ErrorCode::ValidationFailed, 'Only public HTTPS URLs can be downloaded.', 'Use an https:// address of a public web server.');
            }

            try {
                $response = $this->httpClient->request('GET', $url, ['timeout' => 10, 'max_duration' => 60, 'max_redirects' => 0]);
                $status = $response->getStatusCode();

                if ($status >= 300 && $status < 400) {
                    $location = $response->getHeaders(false)['location'][0] ?? null;
                    $response->cancel();

                    if (!\is_string($location) || '' === $location) {
                        throw new \RuntimeException('Redirect without location.');
                    }

                    $url = $this->absolute($location, $url);

                    continue;
                }

                if (200 !== $status) {
                    throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The download failed with HTTP status %d.', $status));
                }

                $length = $response->getHeaders(false)['content-length'][0] ?? null;

                if (is_numeric($length) && $maxBytes > 0 && (int) $length > $maxBytes) {
                    $response->cancel();

                    throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The file is too large (%d bytes, maximum %d bytes).', (int) $length, $maxBytes));
                }

                $contents = '';

                foreach ($this->httpClient->stream($response) as $chunk) {
                    $contents .= $chunk->getContent();

                    if ($maxBytes > 0 && \strlen($contents) > $maxBytes) {
                        $response->cancel();

                        throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The file is too large (more than %d bytes).', $maxBytes));
                    }
                }

                return ['contents' => $contents, 'name' => rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)))];
            } catch (ToolException $e) {
                throw $e;
            } catch (\Throwable $e) {
                $this->logger?->warning('Could not download {url}: {reason}', ['url' => $url, 'reason' => $e->getMessage()]);

                throw new ToolException(ErrorCode::ValidationFailed, 'The file could not be downloaded.', 'Check that the URL is publicly reachable over HTTPS.');
            }
        }

        throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Too many redirects (more than %d).', self::MAX_REDIRECTS));
    }

    private function absolute(string $location, string $base): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $location)) {
            return $location;
        }

        $parts = parse_url($base);
        $origin = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($location, '//')) {
            return ($parts['scheme'] ?? 'https').':'.$location;
        }

        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        $path = (string) ($parts['path'] ?? '/');

        return $origin.substr($path, 0, (int) strrpos($path, '/') + 1).$location;
    }
}
