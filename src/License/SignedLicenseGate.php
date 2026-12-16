<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

use Symfony\Component\HttpFoundation\RequestStack;
use ThDsgn\ContaoMcpBundle\Config\ConfigRepository;

/**
 * Checks the stored, signed token offline on every tool call. Never contacts the
 * license server and never throws: if anything is wrong, the tools answer with
 * "license_inactive" while Contao itself keeps working.
 */
class SignedLicenseGate implements LicenseGateInterface
{
    public const REMINDER_DAYS = 3;

    /**
     * Tolerance for a token issued "in the future" by a server with a faster clock.
     */
    public const CLOCK_SKEW = 300;

    private const WHERE = 'Contao back end, System > MCP server > License';

    public function __construct(
        private readonly ConfigRepository $configRepository,
        private readonly LicenseStorage $storage,
        private readonly TokenVerifier $verifier,
        private readonly LicenseClient $client,
        private readonly RequestStack|null $requestStack = null,
    ) {
    }

    public function isActive(): bool
    {
        return $this->evaluate()->active;
    }

    public function status(): LicenseStatus
    {
        return $this->evaluate()->toStatus();
    }

    public function evaluate(int|null $now = null): LicenseEvaluation
    {
        $now ??= time();

        try {
            return $this->doEvaluate($now);
        } catch (\Throwable) {
            return new LicenseEvaluation(LicenseEvaluation::UNLICENSED, false, 'invalid_token', 'The license could not be checked. '.self::hintWhere());
        }
    }

    /**
     * The licensed domain of this installation: host of the public address
     * (backend_url), normalized. Null without a public address.
     */
    public function currentDomain(): string|null
    {
        $backendUrl = $this->configRepository->get()->backendUrl;

        return null === $backendUrl ? null : DomainRules::normalize($backendUrl);
    }

    /**
     * Development hosts are free. Without a public address the request host decides;
     * with one, both the public address and the request (if any) must be development
     * hosts. A request must also come from a loopback or private address, so a
     * production site cannot unlock itself with a fake development host name.
     */
    public function isDevelopment(): bool
    {
        $domain = $this->currentDomain();
        $request = $this->requestStack?->getMainRequest();
        $requestHost = null === $request ? null : DomainRules::normalize($request->getHost());
        $candidate = $domain ?? $requestHost;

        if (null === $candidate || !DomainRules::isDevelopmentHost($candidate)) {
            return false;
        }

        if (null === $request) {
            return true;
        }

        $clientIp = (string) $request->getClientIp();

        return null !== $requestHost
            && DomainRules::isDevelopmentHost($requestHost)
            && false !== filter_var($clientIp, FILTER_VALIDATE_IP)
            && false === filter_var($clientIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    private function doEvaluate(int $now): LicenseEvaluation
    {
        $domain = $this->currentDomain();

        if ($this->isDevelopment()) {
            return new LicenseEvaluation(LicenseEvaluation::DEVELOPMENT, true, domain: $domain);
        }

        if (!$this->storage->isReadable()) {
            return new LicenseEvaluation(LicenseEvaluation::UNLICENSED, false, 'unreadable', 'The license file var/mcp/license.json cannot be read. Check its owner and permissions: it must belong to the web server user. Run contao:mcp:license as that user.', $domain);
        }

        $stored = $this->storage->load();
        $portalUrl = $stored->portalUrl ?? $this->client->getWebsiteUrl();
        $checkoutUrl = null === $stored->licenseId ? null : ($stored->checkoutUrl ?? $this->client->getCheckoutUrl($stored->licenseId));

        if (null === $stored->token) {
            return match ($stored->notice) {
                LicenseEvaluation::EXPIRED => new LicenseEvaluation(LicenseEvaluation::EXPIRED, false, 'expired', 'The license of this installation has expired. Renew the subscription: '.($checkoutUrl ?? $portalUrl), $domain, licenseId: $stored->licenseId, checkoutUrl: $checkoutUrl, portalUrl: $portalUrl),
                LicenseEvaluation::REVOKED => new LicenseEvaluation(LicenseEvaluation::REVOKED, false, 'revoked', 'The license of this installation was revoked. Contact th-dsgn: '.$portalUrl, $domain, licenseId: $stored->licenseId, portalUrl: $portalUrl),
                'invalid_secret' => new LicenseEvaluation(LicenseEvaluation::UNLICENSED, false, 'replaced', 'The license was activated on another installation. Enter the license key again to move it back ('.self::WHERE.').', $domain, portalUrl: $portalUrl),
                default => new LicenseEvaluation(LicenseEvaluation::UNLICENSED, false, null, 'This installation has no MCP license yet. Start the free trial or enter a license key ('.self::WHERE.').', $domain, portalUrl: $portalUrl),
            };
        }

        try {
            $token = $this->verifier->parse($stored->token);
        } catch (InvalidTokenException) {
            return new LicenseEvaluation(LicenseEvaluation::INVALID, false, 'invalid_token', 'The stored license token is invalid. Enter the license key again ('.self::WHERE.').', $domain, portalUrl: $portalUrl);
        }

        $invalid = static fn (string $reason, string $message): LicenseEvaluation => new LicenseEvaluation(LicenseEvaluation::INVALID, false, $reason, $message, $domain, $token, $token->licenseId, portalUrl: $portalUrl);

        if ($token->instanceId !== $stored->instanceId) {
            return $invalid('instance_mismatch', 'The license token belongs to another installation. Enter the license key again ('.self::WHERE.').');
        }

        if (null === $domain) {
            return $invalid('no_domain', 'The public address (backend_url) is not set, so the licensed domain cannot be checked. Set it in the MCP server configuration.');
        }

        if (!DomainRules::covers($token->domain, $domain)) {
            return $invalid('domain_mismatch', \sprintf('The license is for "%s", but this installation runs on "%s". Move the license to the new domain in the customer portal: %s', $token->domain, $domain, $portalUrl));
        }

        if ($token->issuedAt > $now + self::CLOCK_SKEW || !\in_array($token->state, LicenseToken::STATES, true)) {
            return $invalid('invalid_token', 'The stored license token is invalid. Check the server clock or enter the license key again ('.self::WHERE.').');
        }

        if ($now >= $token->expiresAt) {
            return new LicenseEvaluation(
                LicenseEvaluation::EXPIRED,
                false,
                'expired',
                LicenseEvaluation::TRIAL === $token->state
                    ? 'The free trial has ended. Subscribe to keep using the MCP tools: '.($checkoutUrl ?? $portalUrl)
                    : 'The license could not be renewed and has expired. Check the subscription in the customer portal: '.$portalUrl,
                $domain,
                $token,
                $token->licenseId,
                0,
                $checkoutUrl,
                $portalUrl,
            );
        }

        $end = LicenseEvaluation::PAST_DUE === $token->state ? $token->expiresAt : $token->until;
        $daysLeft = null === $end ? null : max(0, (int) ceil(($end - $now) / 86400));
        $reason = null;
        $message = null;

        if (LicenseEvaluation::TRIAL === $token->state && null !== $daysLeft && $daysLeft <= self::REMINDER_DAYS) {
            $reason = 'trial_ending';
            $message = \sprintf('The free trial ends on %s. Subscribe to keep using the MCP tools: %s', gmdate('Y-m-d', (int) $end), $checkoutUrl ?? $portalUrl);
        } elseif (LicenseEvaluation::PAST_DUE === $token->state) {
            $reason = 'past_due';
            $message = \sprintf('The last payment failed. Update the payment method in the customer portal before %s, otherwise the MCP tools stop: %s', gmdate('Y-m-d', $token->expiresAt), $portalUrl);
        } elseif ('domain_mismatch' === $stored->notice) {
            $reason = 'domain_mismatch';
            $message = \sprintf('The license server reports a different domain for this license. The current token stays valid until %s. Check the domain in the customer portal: %s', gmdate('Y-m-d', $token->expiresAt), $portalUrl);
        }

        return new LicenseEvaluation($token->state, true, $reason, $message, $domain, $token, $token->licenseId, $daysLeft, LicenseEvaluation::TRIAL === $token->state ? $checkoutUrl : null, $portalUrl);
    }

    private static function hintWhere(): string
    {
        return 'Open the '.self::WHERE.'.';
    }
}
