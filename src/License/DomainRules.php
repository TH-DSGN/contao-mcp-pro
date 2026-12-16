<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

/**
 * Domain normalization, coverage and development hosts (docs/LICENSE-API.md,
 * section 5). The license server applies the same rules.
 */
final class DomainRules
{
    public const STAGING_PREFIXES = ['staging.', 'dev.', 'update.'];

    public const DEVELOPMENT_SUFFIXES = ['.localhost', '.test', '.local', '.ddev.site', '.lndo.site', '.docksal.site'];

    /**
     * Host of a URL or a bare host, lowercased, IDN as punycode, one leading "www."
     * removed. Null if there is no usable host.
     */
    public static function normalize(string $urlOrHost): string|null
    {
        $value = trim($urlOrHost);

        if ('' === $value) {
            return null;
        }

        $host = str_contains($value, '://') ? parse_url($value, PHP_URL_HOST) : parse_url('http://'.$value, PHP_URL_HOST);

        if (!\is_string($host) || '' === $host) {
            return null;
        }

        $host = rtrim(mb_strtolower($host), '.');

        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            return substr($host, 1, -1);
        }

        if (false !== filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }

        $ascii = idn_to_ascii($host, IDNA_DEFAULT | IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);

        if (false === $ascii || '' === $ascii) {
            return null;
        }

        if (str_starts_with($ascii, 'www.')) {
            $ascii = substr($ascii, 4);
        }

        return '' === $ascii ? null : $ascii;
    }

    /**
     * Development hosts are always free and never contact the license server.
     */
    public static function isDevelopmentHost(string $host): bool
    {
        $host = mb_strtolower(trim($host, '[]'));

        if ('localhost' === $host || false !== filter_var($host, FILTER_VALIDATE_IP)) {
            return true;
        }

        foreach (self::DEVELOPMENT_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a license for $licensed (normalized) covers $current (normalized): the
     * domain itself (www is already removed) and its staging subdomains.
     */
    public static function covers(string $licensed, string $current): bool
    {
        if ($licensed === $current) {
            return true;
        }

        foreach (self::STAGING_PREFIXES as $prefix) {
            if ($prefix.$licensed === $current) {
                return true;
            }
        }

        return false;
    }
}
