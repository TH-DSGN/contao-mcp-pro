<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\OAuthKeyStore;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository\TokenStore;

#[AsCommand(name: 'contao:mcp:oauth:rotate-keys', description: 'Replaces the OAuth signing and encryption keys. All OAuth clients have to authorize again.')]
final class OAuthRotateKeysCommand extends Command
{
    public function __construct(
        private readonly OAuthKeyStore $keyStore,
        private readonly TokenStore $tokenStore,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', 'f', InputOption::VALUE_NONE, 'Do not ask for confirmation');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$input->getOption('force') && !$io->confirm('All issued OAuth tokens become invalid and every connected client has to authorize again. Continue?', false)) {
            return Command::SUCCESS;
        }

        $this->keyStore->rotate();
        $removed = $this->tokenStore->deleteAll();

        $io->success(\sprintf('New OAuth keys created, %d token(s) removed. Personal API tokens are not affected.', $removed));

        return Command::SUCCESS;
    }
}
