<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCronJob;
use Psr\Log\LoggerInterface;

/**
 * Renews the license token once it is older than an hour. A server that is down
 * changes nothing: the token stays valid until it expires.
 */
#[AsCronJob('hourly')]
final class LicenseRefreshCron
{
    public function __construct(
        private readonly LicenseManager $manager,
        private readonly LoggerInterface|null $logger = null,
    ) {
    }

    public function __invoke(): void
    {
        try {
            $result = $this->manager->refresh();
        } catch (\Throwable $e) {
            $this->logger?->warning('Contao MCP license refresh failed: {message}', ['message' => $e->getMessage()]);

            return;
        }

        if (!$result->success && !\in_array($result->code, ['development_host', 'no_domain', 'server_unavailable'], true)) {
            $this->logger?->warning('Contao MCP license refresh: {code}', ['code' => $result->code]);
        }
    }
}
