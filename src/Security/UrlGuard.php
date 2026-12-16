<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Security;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Checks URLs before the server fetches them (client ID metadata documents, later
 * uploads by URL). The HTTP client additionally blocks private networks after DNS
 * resolution (NoPrivateNetworkHttpClient).
 */
final class UrlGuard
{
    private const PRIVATE_RANGES = [
        '0.0.0.0/8',
        '10.0.0.0/8',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '169.254.0.0/16',
        '172.16.0.0/12',
        '192.0.0.0/24',
        '192.168.0.0/16',
        '198.18.0.0/15',
        '224.0.0.0/4',
        '240.0.0.0/4',
        '::/128',
        '::1/128',
        'fc00::/7',
        'fe80::/10',
        'ff00::/8',
        '::ffff:0:0/96',
    ];

    /**
     * An HTTPS URL without credentials and fragment, whose host is a name or a public
     * IP address.
     */
    public static function isPublicHttpsUrl(string $url, int $maxLength = 2048): bool
    {
        if (\strlen($url) > $maxLength || 1 === preg_match('/[\s\x00-\x1f\x7f\\\\]/', $url)) {
            return false;
        }

        $parts = parse_url($url);

        if (!\is_array($parts) || 'https' !== strtolower($parts['scheme'] ?? '') || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return false;
        }

        $host = strtolower(trim($parts['host'], '[]'));

        if ('' === $host || 'localhost' === $host || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }

        if (false !== filter_var($host, FILTER_VALIDATE_IP)) {
            return !IpUtils::checkIp($host, self::PRIVATE_RANGES);
        }

        // Host names need a dot and must not end with one
        return str_contains($host, '.') && !str_ends_with($host, '.');
    }

    /**
     * Redirect URIs of OAuth clients: HTTPS, or HTTP on a loopback address for native
     * apps (RFC 8252). No fragments.
     */
    public static function isValidRedirectUri(string $uri): bool
    {
        if (\strlen($uri) > 2048 || 1 === preg_match('/[\s\x00-\x1f\x7f]/', $uri)) {
            return false;
        }

        $parts = parse_url($uri);

        if (!\is_array($parts) || !isset($parts['scheme'], $parts['host']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower(trim($parts['host'], '[]'));

        if ('https' === $scheme) {
            return true;
        }

        return 'http' === $scheme && \in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }
}
