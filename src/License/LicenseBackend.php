<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * License tab of the "MCP server" back end module: state, trial, license key.
 * Kept apart from McpServerBackend so the core bundle merges stay small.
 */
class LicenseBackend
{
    /**
     * Renew at most once a minute when the tab is opened.
     */
    public const TAB_REFRESH_AGE = 60;

    public function __construct(
        private readonly SignedLicenseGate $gate,
        private readonly LicenseManager $manager,
        private readonly LicenseClient $client,
        private readonly LicenseStorage $storage,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        if (!$this->gate->isDevelopment()) {
            $this->manager->refresh(self::TAB_REFRESH_AGE);
        }

        $evaluation = $this->gate->evaluate();
        $website = $this->client->getWebsiteUrl();
        $stored = $this->storage->load();

        return [
            'evaluation' => $evaluation,
            'valid_until' => $evaluation->validUntil(),
            'expires_at' => $evaluation->token?->expiresAt,
            'checkout_url' => $evaluation->checkoutUrl ?? (null === $evaluation->licenseId ? $website.'/kaufen' : $this->client->getCheckoutUrl($evaluation->licenseId)),
            'portal_url' => $evaluation->portalUrl ?? $website,
            'terms_url' => LicenseClient::TERMS_URL,
            'privacy_url' => LicenseClient::PRIVACY_URL,
            'development' => LicenseEvaluation::DEVELOPMENT === $evaluation->state,
            'can_start_trial' => LicenseEvaluation::UNLICENSED === $evaluation->state && null !== $evaluation->domain && null === $stored->licenseId,
            'has_license' => null !== $stored->licenseId,
            'reminder' => \in_array($evaluation->reason, ['trial_ending', 'past_due', 'domain_mismatch'], true),
        ];
    }

    /**
     * @return array{0: bool, 1: string}|null success and message, null for foreign actions
     */
    public function handlePost(Request $request): array|null
    {
        $post = $request->request;

        $result = match ((string) $post->get('action')) {
            'license_trial' => $this->manager->startTrial((string) $post->get('email'), '1' === $post->get('accept_terms')),
            'license_activate' => $this->manager->activate((string) $post->get('license_key')),
            'license_refresh' => $this->manager->refresh(0),
            default => null,
        };

        return null === $result ? null : [$result->success, $this->message($result)];
    }

    public function message(LicenseActionResult $result): string
    {
        $key = 'MCP_LICENSE.'.($result->success ? 'result_' : 'error_').$result->code;
        $message = $this->translator->trans($key, [], 'contao_mcp_license');

        if ($message === $key) {
            $message = $this->translator->trans($result->success ? 'MCP_LICENSE.result_unchanged' : 'MCP_LICENSE.error_unknown', [], 'contao_mcp_license').' ('.$result->code.')';
        }

        if (null !== $result->serverMessage) {
            $message .= ' '.$result->serverMessage;
        }

        if (null !== $result->portalUrl) {
            $message .= ' '.$result->portalUrl;
        }

        return $message;
    }
}
