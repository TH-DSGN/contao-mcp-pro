<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth;

use ThDsgn\ContaoMcpBundle\Security\UrlGuard;

/**
 * Validated client metadata (client ID metadata document or registration
 * request). Only public clients without secrets are accepted.
 */
final class ClientMetadata
{
    public const MAX_REDIRECT_URIS = 10;

    /**
     * @param list<string> $redirectUris
     */
    public function __construct(
        public readonly string $name,
        public readonly array $redirectUris,
    ) {
    }

    /**
     * @param array<mixed> $data
     * @param bool         $strictAuthMethod false for registration requests (RFC 7591)
     *
     * @throws \InvalidArgumentException with a message that may be shown to the client
     */
    public static function fromArray(array $data, string $fallbackName, bool $strictAuthMethod = true): self
    {
        $redirectUris = $data['redirect_uris'] ?? null;

        if (!\is_array($redirectUris) || [] === $redirectUris || \count($redirectUris) > self::MAX_REDIRECT_URIS || !array_is_list($redirectUris)) {
            throw new \InvalidArgumentException(\sprintf('redirect_uris must be a list of 1 to %d URIs.', self::MAX_REDIRECT_URIS));
        }

        foreach ($redirectUris as $uri) {
            if (!\is_string($uri) || !UrlGuard::isValidRedirectUri($uri)) {
                throw new \InvalidArgumentException('Every redirect URI must use HTTPS (or HTTP on a loopback address) and must not contain a fragment.');
            }
        }

        $authMethod = $data['token_endpoint_auth_method'] ?? 'none';

        // RFC 7591 lets the server register a public client instead of the requested
        // method; client ID metadata documents must say "none".
        if ($strictAuthMethod && 'none' !== $authMethod) {
            throw new \InvalidArgumentException('Only public clients are supported (token_endpoint_auth_method "none" with PKCE).');
        }

        if (isset($data['grant_types']) && (!\is_array($data['grant_types']) || !\in_array('authorization_code', $data['grant_types'], true))) {
            throw new \InvalidArgumentException('grant_types must include "authorization_code".');
        }

        if (isset($data['response_types']) && (!\is_array($data['response_types']) || !\in_array('code', $data['response_types'], true))) {
            throw new \InvalidArgumentException('response_types must include "code".');
        }

        $name = \is_string($data['client_name'] ?? null) ? self::cleanName($data['client_name']) : '';

        /** @var list<string> $redirectUris */
        return new self('' !== $name ? $name : $fallbackName, array_values(array_unique($redirectUris)));
    }

    private static function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $name));

        return mb_substr($name, 0, 100);
    }
}
