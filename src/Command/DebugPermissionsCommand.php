<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command;

use Contao\BackendUser;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\User\ContaoUserProvider;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use ThDsgn\ContaoMcpBundle\Config\ConfigRepository;
use ThDsgn\ContaoMcpBundle\Security\McpAccessChecker;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ToolRegistry;

#[AsCommand(name: 'contao:mcp:debug-permissions', description: 'Explains why a back end user may or may not use an MCP tool or read a record.')]
final class DebugPermissionsCommand extends Command
{
    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly ContaoUserProvider $userProvider,
        private readonly McpSecurityContext $securityContext,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly McpAccessChecker $accessChecker,
        private readonly PermissionGuard $guard,
        private readonly ToolRegistry $registry,
        private readonly ConfigRepository $configRepository,
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('user', InputArgument::REQUIRED, 'Back end username')
            ->addArgument('tool', InputArgument::OPTIONAL, 'Tool name, e.g. page_list')
            ->addOption('table', null, InputOption::VALUE_REQUIRED, 'Check read access to a record of this table')
            ->addOption('id', null, InputOption::VALUE_REQUIRED, 'Record ID for --table')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $this->framework->initialize();

        $user = $this->userProvider->loadUserByIdentifier((string) $input->getArgument('user'));

        if (!$user instanceof BackendUser) {
            $io->error('Not a back end user.');

            return Command::FAILURE;
        }

        $this->securityContext->runAs(
            $user,
            function () use ($user, $input, $io): void {
                $io->title('MCP permissions of "'.$user->getUserIdentifier().'"');
                $io->definitionList(
                    ['Administrator' => $user->isAdmin ? 'yes' : 'no'],
                    ['Permission inheritance' => (string) $user->inherit],
                    ['Groups' => implode(', ', array_map('strval', (array) $user->groups)) ?: '-'],
                    ['Modules' => implode(', ', (array) $user->modules) ?: '-'],
                    ['Page mounts' => implode(', ', array_map('strval', (array) $user->pagemounts)) ?: '-'],
                    ['MCP access' => $this->accessChecker->hasAccess($user) ? 'granted' : 'DENIED (mcp_access_denied)'],
                );

                if (null !== ($tool = $input->getArgument('tool'))) {
                    $this->explainTool((string) $tool, $io);
                }

                if (null !== ($table = $input->getOption('table'))) {
                    $this->explainRecord((string) $table, (int) $input->getOption('id'), $io);
                }
            },
        );

        return Command::SUCCESS;
    }

    private function explainTool(string $name, SymfonyStyle $io): void
    {
        if (!$this->registry->has($name)) {
            $io->error(\sprintf('Unknown tool "%s".', $name));

            return;
        }

        $tool = $this->registry->get($name);
        $missing = $this->registry->missingPackage($tool);

        $enabled = \array_key_exists($name, $this->registry->enabled($this->configRepository->get()));

        $io->section('Tool '.$name);
        $io->definitionList(
            [
                'Enabled' => match (true) {
                    $enabled => 'yes',
                    null !== $missing => \sprintf('no (needs the package %s, which is not installed)', $missing),
                    default => 'no (switched off in the MCP configuration)',
                },
            ],
            ['Base tool' => $tool->isBaseTool() ? 'yes' : 'no'],
        );
    }

    private function explainRecord(string $table, int $id, SymfonyStyle $io): void
    {
        if (1 !== preg_match('/^tl_[a-z0-9_]+$/', $table)) {
            $io->error('Invalid table name.');

            return;
        }

        $row = $this->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE id = ?', $this->connection->quoteIdentifier($table)), [$id]);

        if (false === $row) {
            $io->error(\sprintf('%s.%d does not exist.', $table, $id));

            return;
        }

        $this->guard->loadDca($table);
        $read = $this->authorizationChecker->isGranted(ContaoCorePermissions::DC_PREFIX.$table, new ReadAction($table, $row));

        $io->section(\sprintf('Record %s.%d', $table, $id));
        $io->definitionList(['Read (voter contao_dc.'.$table.')' => $read ? 'granted' : 'denied']);

        if ('tl_page' === $table) {
            $io->definitionList(['Page mount (contao_user.pagemounts)' => $this->authorizationChecker->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_PAGE, $id) ? 'granted' : 'denied']);
        }
    }
}
