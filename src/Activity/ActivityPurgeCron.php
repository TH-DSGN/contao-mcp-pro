<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Activity;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCronJob;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository\ClientRepository;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository\TokenStore;

/**
 * Daily cleanup: activity log entries after the retention period, expired and
 * revoked OAuth tokens, unused OAuth clients.
 */
#[AsCronJob('daily')]
final class ActivityPurgeCron
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly TokenStore $tokenStore,
        private readonly ClientRepository $clientRepository,
    ) {
    }

    public function __invoke(): void
    {
        $this->activityLogger->purge();
        $this->tokenStore->purge();
        $this->clientRepository->purgeUnused();
    }
}
