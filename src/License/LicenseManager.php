<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

use Psr\Log\LoggerInterface;

/**
 * Starts the trial, activates a license key and renews the token. Reacts to every
 * response documented in docs/LICENSE-API.md, section 4. Never throws: a failing
 * server or file system ends in an error result.
 */
class LicenseManager
{
    public const REFRESH_INTERVAL = 3600;

    public const KEY_PATTERN = '/^CMCP(-[0-9A-HJKMNP-TV-Z]{4}){4}$/';

    public function __construct(
        private readonly LicenseStorage $storage,
        private readonly LicenseClient $client,
        private readonly TokenVerifier $verifier,
        private readonly SignedLicenseGate $gate,
        private readonly LoggerInterface|null $logger = null,
    ) {
    }

    public function startTrial(string $email, bool $acceptTerms): LicenseActionResult
    {
        $email = trim($email);

        if (!$acceptTerms) {
            return LicenseActionResult::error('terms_required');
        }

        if (false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return LicenseActionResult::error('invalid_email');
        }

        return $this->withClient(
            function (array $client) use ($email): LicenseActionResult {
                $response = $this->client->trial($client, $email);

                if (201 !== $response->status) {
                    return $this->failure($response);
                }

                return $this->storeIssued($response, $client['instance_id'], 'trial_started', $response->url('checkout_url'));
            },
        );
    }

    public function activate(string $licenseKey): LicenseActionResult
    {
        $licenseKey = strtoupper(trim($licenseKey));

        if (1 !== preg_match(self::KEY_PATTERN, $licenseKey)) {
            return LicenseActionResult::error('invalid_key_format');
        }

        return $this->withClient(
            function (array $client) use ($licenseKey): LicenseActionResult {
                $response = $this->client->activate($client, $licenseKey);

                if (200 !== $response->status) {
                    return $this->failure($response);
                }

                return $this->storeIssued($response, $client['instance_id'], 'activated');
            },
        );
    }

    /**
     * Renews the token when the last token or attempt is older than $maxAge seconds.
     */
    public function refresh(int $maxAge = self::REFRESH_INTERVAL, int|null $now = null): LicenseActionResult
    {
        $now ??= time();
        $stored = $this->storage->load();

        if (null === $stored->licenseId || null === $stored->instanceSecret) {
            return LicenseActionResult::ok('not_licensed');
        }

        $issuedAt = 0;

        if (null !== $stored->token) {
            try {
                $issuedAt = $this->verifier->parse($stored->token)->issuedAt;
            } catch (InvalidTokenException) {
                // Renew an unreadable token right away
            }
        }

        if ($now - max($issuedAt, $stored->lastRefreshAttempt) < $maxAge) {
            return LicenseActionResult::ok('not_due');
        }

        $licenseId = $stored->licenseId;
        $secret = $stored->instanceSecret;

        return $this->withClient(
            function (array $client) use ($licenseId, $secret, $now): LicenseActionResult {
                $response = $this->client->refresh($client, $licenseId, $secret);

                $stored = $this->storage->load()
                    ->with(['last_refresh_attempt' => $now])
                ;

                if (200 === $response->status) {
                    $token = $response->string('token');

                    if (null === $token || !$this->isOwnToken($token, $client['instance_id'])) {
                        $this->storage->save($stored);

                        return LicenseActionResult::error('invalid_response');
                    }

                    $this->storage->save($stored
                        ->with(['token' => $token, 'notice' => null, 'portal_url' => null, 'last_refresh_success' => $now]));

                    return LicenseActionResult::ok('refreshed');
                }

                $error = $response->error();

                if (401 === $response->status && 'invalid_secret' === $error) {
                    // Another installation took over the license
                    $this->storage->save($stored
                        ->with(['token' => null, 'instance_secret' => null, 'license_id' => null, 'checkout_url' => null, 'notice' => 'invalid_secret', 'portal_url' => null]));
                } elseif (409 === $response->status && 'domain_mismatch' === $error) {
                    // Keep the token until it expires
                    $this->storage->save($stored
                        ->with(['notice' => 'domain_mismatch', 'portal_url' => $response->url('portal_url')]));
                } elseif (410 === $response->status && \in_array($error, ['expired', 'revoked'], true)) {
                    // Keep license ID and secret: after a payment the next refresh revives the license
                    $this->storage->save($stored
                        ->with(['token' => null, 'notice' => $error, 'portal_url' => $response->url('portal_url')]));
                } else {
                    $this->storage->save($stored);
                }

                return $this->failure($response);
            },
        );
    }

    /**
     * @param \Closure(array<string, string>): LicenseActionResult $action
     */
    private function withClient(\Closure $action): LicenseActionResult
    {
        if ($this->gate->isDevelopment()) {
            return LicenseActionResult::error('development_host');
        }

        $domain = $this->gate->currentDomain();

        if (null === $domain) {
            return LicenseActionResult::error('no_domain');
        }

        if (DomainRules::isDevelopmentHost($domain)) {
            return LicenseActionResult::error('development_host');
        }

        try {
            return $action(LicenseClient::clientFields($this->storage->instanceId(), $domain));
        } catch (\RuntimeException $e) {
            $this->logger?->error('Contao MCP license: {message}', ['message' => $e->getMessage()]);

            return LicenseActionResult::error('storage_failed');
        }
    }

    private function storeIssued(LicenseResponse $response, string $instanceId, string $code, string|null $checkoutUrl = null): LicenseActionResult
    {
        $token = $response->string('token');
        $secret = $response->string('instance_secret');
        $licenseId = $response->string('license_id');

        if (null === $token || null === $secret || null === $licenseId || !$this->isOwnToken($token, $instanceId)) {
            return LicenseActionResult::error('invalid_response');
        }

        $this->storage->save($this->storage->load()
            ->with([
                'token' => $token,
                'instance_secret' => $secret,
                'license_id' => $licenseId,
                'checkout_url' => $checkoutUrl,
                'notice' => null,
                'portal_url' => null,
                'last_refresh_success' => time(),
            ]));

        return LicenseActionResult::ok($code);
    }

    private function isOwnToken(string $token, string $instanceId): bool
    {
        try {
            return $this->verifier->parse($token)->instanceId === $instanceId;
        } catch (InvalidTokenException) {
            return false;
        }
    }

    private function failure(LicenseResponse $response): LicenseActionResult
    {
        if ($response->isUnavailable()) {
            return LicenseActionResult::error(429 === $response->status ? 'rate_limited' : 'server_unavailable');
        }

        return LicenseActionResult::error($response->error() ?? 'invalid_response', $response);
    }
}
