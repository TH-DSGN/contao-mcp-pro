<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use ThDsgn\ContaoMcpBundle\Auth\ApiTokenManager;

#[AsCommand(name: 'contao:mcp:token', description: 'Creates, lists and revokes personal MCP API tokens.')]
final class TokenCommand extends Command
{
    public function __construct(
        private readonly ApiTokenManager $tokenManager,
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::REQUIRED, 'create, list or revoke')
            ->addOption('user', 'u', InputOption::VALUE_REQUIRED, 'Back end username (create, list)')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Token name, e.g. "Claude Code laptop" (create)')
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Lifetime in days (create)', '90')
            ->addOption('id', null, InputOption::VALUE_REQUIRED, 'Token ID (revoke)')
            ->addOption('quiet-token', null, InputOption::VALUE_NONE, 'Only print the token (create), for scripts')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        return match ($input->getArgument('action')) {
            'create' => $this->create($input, $io, $output),
            'list' => $this->list($input, $io),
            'revoke' => $this->revoke($input, $io),
            default => $this->fail($io, 'Unknown action. Use create, list or revoke.'),
        };
    }

    private function create(InputInterface $input, SymfonyStyle $io, OutputInterface $output): int
    {
        $userId = $this->resolveUserId($input->getOption('user'));

        if (null === $userId) {
            return $this->fail($io, 'Please pass an existing back end username with --user.');
        }

        try {
            [$token, $plain] = $this->tokenManager->create($userId, (string) ($input->getOption('name') ?? 'MCP token'), (int) $input->getOption('days'));
        } catch (\InvalidArgumentException $e) {
            return $this->fail($io, $e->getMessage());
        }

        if ($input->getOption('quiet-token')) {
            $output->writeln($plain);

            return Command::SUCCESS;
        }

        $io->success(\sprintf('Token #%d "%s" created, valid until %s.', $token->id, $token->name, date('Y-m-d', $token->expiresAt)));
        $io->writeln('Copy it now, it will not be shown again:');
        $io->newLine();
        $io->writeln('  '.$plain);
        $io->newLine();

        return Command::SUCCESS;
    }

    private function list(InputInterface $input, SymfonyStyle $io): int
    {
        $userId = null;

        if (null !== $input->getOption('user')) {
            $userId = $this->resolveUserId($input->getOption('user'));

            if (null === $userId) {
                return $this->fail($io, 'Unknown back end username.');
            }
        }

        $now = time();
        $rows = [];

        foreach ($this->tokenManager->findByUser($userId) as $token) {
            $rows[] = [
                $token->id,
                $this->connection->fetchOne('SELECT username FROM tl_user WHERE id = ?', [$token->userId]) ?: '#'.$token->userId,
                $token->name,
                '…'.$token->hint,
                date('Y-m-d', $token->expiresAt),
                $token->lastUsedAt > 0 ? date('Y-m-d H:i', $token->lastUsedAt) : '-',
                $token->revokedAt > 0 ? 'revoked' : ($token->isValidAt($now) ? 'active' : 'expired'),
            ];
        }

        $io->table(['ID', 'User', 'Name', 'Token', 'Expires', 'Last used', 'State'], $rows);

        return Command::SUCCESS;
    }

    private function revoke(InputInterface $input, SymfonyStyle $io): int
    {
        $id = (int) $input->getOption('id');

        if ($id < 1) {
            return $this->fail($io, 'Please pass the token ID with --id.');
        }

        if (!$this->tokenManager->revoke($id)) {
            return $this->fail($io, 'Token not found or already revoked.');
        }

        $io->success(\sprintf('Token #%d revoked.', $id));

        return Command::SUCCESS;
    }

    private function resolveUserId(mixed $username): int|null
    {
        if (!\is_string($username) || '' === $username) {
            return null;
        }

        $id = $this->connection->fetchOne('SELECT id FROM tl_user WHERE username = ?', [$username]);

        return false === $id ? null : (int) $id;
    }

    private function fail(SymfonyStyle $io, string $message): int
    {
        $io->error($message);

        return Command::FAILURE;
    }
}
