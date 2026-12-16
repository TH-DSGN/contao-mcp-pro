<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

/**
 * Payload of a token whose signature was verified (docs/LICENSE-API.md, section 3).
 */
final class LicenseToken
{
    public const STATES = ['trial', 'active', 'past_due', 'free'];

    public function __construct(
        public readonly string $licenseId,
        public readonly string $instanceId,
        public readonly string $domain,
        public readonly string $state,
        public readonly string|null $plan,
        public readonly int $issuedAt,
        public readonly int|null $until,
        public readonly int $expiresAt,
    ) {
    }
}
