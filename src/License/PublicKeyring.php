<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

/**
 * Public Ed25519 keys of the license server, by key ID ("kid"). New keys are
 * shipped with a bundle update before the server uses them (docs/LICENSE-API.md,
 * section 7). Only public keys belong here: the private key never leaves the
 * license server.
 */
class PublicKeyring
{
    /**
     * kid => base64 encoded 32 byte public key of lizenz.th-dsgn.de.
     */
    public const KEYS = [
        'prod2027' => 'iWn8/oTfYedxta3QwOYT07b264MFjyh9YCr6spaPJHA=',
    ];

    /**
     * @var array<string, non-empty-string> kid => raw 32 byte public key
     */
    private readonly array $keys;

    /**
     * @param array<string, string>|null $keys kid => base64 public key, for tests and the smoke test
     */
    public function __construct(array|null $keys = null)
    {
        $decoded = [];

        foreach ($keys ?? static::KEYS as $kid => $key) {
            $raw = base64_decode($key, true);

            if (1 === preg_match('/^[a-z0-9]{1,16}$/', (string) $kid) && false !== $raw && '' !== $raw && SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES === \strlen($raw)) {
                $decoded[(string) $kid] = $raw;
            }
        }

        $this->keys = $decoded;
    }

    /**
     * @return non-empty-string|null
     */
    public function get(string $kid): string|null
    {
        return $this->keys[$kid] ?? null;
    }

    public function isEmpty(): bool
    {
        return [] === $this->keys;
    }
}
