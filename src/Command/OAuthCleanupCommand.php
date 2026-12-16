<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use ThDsgn\ContaoMcpBundle\Activity\ActivityLogger;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository\ClientRepository;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository\TokenStore;

#[AsCommand(name: 'contao:mcp:oauth:cleanup', description: 'Removes expired and revoked OAuth tokens, unused clients and old activity log entries.')]
final class OAuthCleanupCommand extends Command
{
    public function __construct(
        private readonly TokenStore $tokenStore,
        private readonly ActivityLogger $activityLogger,
        private readonly ClientRepository $clientRepository,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $tokens = $this->tokenStore->purge();
        $activity = $this->activityLogger->purge();
        $clients = $this->clientRepository->purgeUnused();

        (new SymfonyStyle($input, $output))->success(\sprintf('Removed %d OAuth token(s), %d unused client(s) and %d activity log entries.', $tokens, $clients, $activity));

        return Command::SUCCESS;
    }
}
