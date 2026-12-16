<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

/**
 * Contents of var/mcp/license.json. The instance secret authenticates the refresh
 * and is never shown or logged.
 */
final class StoredLicense
{
    public function __construct(
        public readonly string|null $instanceId = null,
        public readonly string|null $token = null,
        public readonly string|null $instanceSecret = null,
        public readonly string|null $licenseId = null,
        public readonly string|null $checkoutUrl = null,
        /**
         * Last server notice that needs attention: invalid_secret, domain_mismatch,
         * expired, revoked.
         */
        public readonly string|null $notice = null,
        public readonly string|null $portalUrl = null,
        public readonly int $lastRefreshAttempt = 0,
        public readonly int $lastRefreshSuccess = 0,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $string = static fn (string $key): string|null => \is_string($data[$key] ?? null) && '' !== $data[$key] ? $data[$key] : null;
        $int = static fn (string $key): int => \is_int($data[$key] ?? null) ? $data[$key] : 0;

        return new self(
            instanceId: $string('instance_id'),
            token: $string('token'),
            instanceSecret: $string('instance_secret'),
            licenseId: $string('license_id'),
            checkoutUrl: $string('checkout_url'),
            notice: $string('notice'),
            portalUrl: $string('portal_url'),
            lastRefreshAttempt: $int('last_refresh_attempt'),
            lastRefreshSuccess: $int('last_refresh_success'),
        );
    }

    /**
     * @return array<string, string|int|null>
     */
    public function toArray(): array
    {
        return [
            'instance_id' => $this->instanceId,
            'token' => $this->token,
            'instance_secret' => $this->instanceSecret,
            'license_id' => $this->licenseId,
            'checkout_url' => $this->checkoutUrl,
            'notice' => $this->notice,
            'portal_url' => $this->portalUrl,
            'last_refresh_attempt' => $this->lastRefreshAttempt,
            'last_refresh_success' => $this->lastRefreshSuccess,
        ];
    }

    /**
     * @param array<string, string|int|null> $changes
     */
    public function with(array $changes): self
    {
        return self::fromArray(array_merge($this->toArray(), $changes));
    }
}
