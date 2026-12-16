<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

/**
 * Per IP address rate limits for the token, registration and authorization endpoints.
 */
class OAuthRateLimiter
{
    private const LIMITS = [
        'token' => ['limit' => 60, 'interval' => '1 minute'],
        'authorize' => ['limit' => 30, 'interval' => '1 minute'],
        'register' => ['limit' => 10, 'interval' => '1 hour'],
    ];

    /**
     * @var array<string, RateLimiterFactory>
     */
    private array $factories = [];

    public function __construct(private readonly CacheItemPoolInterface $cache)
    {
    }

    /**
     * Returns a 429 response if the limit is exceeded, otherwise null.
     */
    public function check(string $endpoint, Request $request): JsonResponse|null
    {
        $limit = $this->factory($endpoint)->create((string) $request->getClientIp())->consume();

        if ($limit->isAccepted()) {
            return null;
        }

        $response = new JsonResponse(['error' => 'slow_down', 'error_description' => 'Too many requests. Please try again later.'], 429);
        $response->headers->set('Retry-After', (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()));
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function factory(string $endpoint): RateLimiterFactory
    {
        return $this->factories[$endpoint] ??= new RateLimiterFactory(
            ['id' => 'contao_mcp_oauth_'.$endpoint, 'policy' => 'sliding_window', ...self::LIMITS[$endpoint]],
            new CacheStorage($this->cache),
        );
    }
}
