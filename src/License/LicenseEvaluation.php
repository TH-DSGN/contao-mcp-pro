<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

/**
 * Result of checking the stored token against this installation. The English
 * message goes to MCP clients; the back end translates state and reason itself.
 */
final class LicenseEvaluation
{
    public const UNLICENSED = 'unlicensed';

    public const DEVELOPMENT = 'development';

    public const TRIAL = 'trial';

    public const ACTIVE = 'active';

    public const PAST_DUE = 'past_due';

    public const FREE = 'free';

    public const EXPIRED = 'expired';

    public const REVOKED = 'revoked';

    /**
     * A token exists but does not belong to this installation or domain.
     */
    public const INVALID = 'invalid';

    public function __construct(
        public readonly string $state,
        public readonly bool $active,
        /**
         * Why the license is inactive or needs attention: no_domain, invalid_token,
         * instance_mismatch, domain_mismatch, replaced, trial_ending, past_due.
         */
        public readonly string|null $reason = null,
        public readonly string|null $message = null,
        public readonly string|null $domain = null,
        public readonly LicenseToken|null $token = null,
        public readonly string|null $licenseId = null,
        public readonly int|null $daysLeft = null,
        public readonly string|null $checkoutUrl = null,
        public readonly string|null $portalUrl = null,
    ) {
    }

    public function validUntil(): \DateTimeImmutable|null
    {
        if (null === $this->token) {
            return null;
        }

        $timestamp = self::PAST_DUE === $this->state ? $this->token->expiresAt : $this->token->until;

        return null === $timestamp ? null : new \DateTimeImmutable('@'.$timestamp);
    }

    public function toStatus(): LicenseStatus
    {
        return new LicenseStatus($this->active, $this->state, $this->validUntil(), $this->message);
    }
}
