<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command;

use Contao\BackendUser;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Security\User\ContaoUserProvider;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use ThDsgn\ContaoMcpBundle\Command\Smoke\SmokeFailure;
use ThDsgn\ContaoMcpBundle\Command\Smoke\SmokeRunner;
use ThDsgn\ContaoMcpBundle\Command\Smoke\SmokeSectionInterface;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolExecutor;
use ThDsgn\ContaoMcpBundle\Tool\ToolRegistry;

#[AsCommand(name: 'contao:mcp:smoke-test', description: 'Calls the MCP tools in process against the real database and cleans up afterwards.')]
final class SmokeTestCommand extends Command
{
    /**
     * @param iterable<SmokeSectionInterface> $sections
     */
    public function __construct(
        private readonly iterable $sections,
        private readonly ToolRegistry $registry,
        private readonly ToolExecutor $executor,
        private readonly ContaoFramework $framework,
        private readonly ContaoUserProvider $userProvider,
        private readonly McpSecurityContext $securityContext,
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('user', 'u', InputOption::VALUE_REQUIRED, 'Back end username to run as (default: the first active administrator)')
            ->addOption('section', 's', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only run these sections')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $this->framework->initialize();

        $username = $input->getOption('user') ?? $this->connection->fetchOne('SELECT username FROM tl_user WHERE admin = 1 AND disable = 0 ORDER BY id LIMIT 1');

        if (!\is_string($username) || '' === $username) {
            $io->error('No back end user found. Pass one with --user.');

            return Command::FAILURE;
        }

        $user = $this->userProvider->loadUserByIdentifier($username);

        if (!$user instanceof BackendUser) {
            $io->error('The user is not a back end user.');

            return Command::FAILURE;
        }

        $runner = new SmokeRunner($this->registry, $this->executor, new ToolContext($user, 'smoke_test'));

        /** @var list<string> $only */
        $only = $input->getOption('section');

        $failed = $this->securityContext->runAs(
            $user,
            function () use ($runner, $only, $io): int {
                $failed = 0;

                foreach ($this->sections as $section) {
                    if ([] !== $only && !\in_array($section->getName(), $only, true)) {
                        continue;
                    }

                    $io->section($section->getName());

                    try {
                        $section->run($runner);
                    } catch (SmokeFailure) {
                        ++$failed;
                    } catch (\Throwable $e) {
                        ++$failed;
                        $io->writeln(\sprintf('  <error>✗ unexpected %s: %s</error>', $e::class, $e->getMessage()));

                        if ($io->isVerbose()) {
                            $io->writeln($e->getTraceAsString());
                        }
                    }

                    foreach ($runner->takeChecks() as [$ok, $label]) {
                        $io->writeln(\sprintf('  %s %s', $ok ? '<info>✓</info>' : '<error>✗</error>', $label));
                    }
                }

                return $failed;
            },
        );

        if ($failed > 0) {
            $io->error(\sprintf('%d section(s) failed.', $failed));

            return Command::FAILURE;
        }

        $io->success('All smoke tests passed.');

        return Command::SUCCESS;
    }
}
