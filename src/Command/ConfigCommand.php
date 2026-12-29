<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use ThDsgn\ContaoMcpBundle\Config\AuthMode;
use ThDsgn\ContaoMcpBundle\Config\ConfigRepository;

#[AsCommand(name: 'contao:mcp:config', description: 'Shows or changes the MCP server configuration (var/mcp/config.json).')]
final class ConfigCommand extends Command
{
    public function __construct(private readonly ConfigRepository $configRepository)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('backend-url', null, InputOption::VALUE_REQUIRED, 'Public base URL, e.g. https://www.example.com')
            ->addOption('path', null, InputOption::VALUE_REQUIRED, 'Endpoint path, default /mcp')
            ->addOption('auth-mode', null, InputOption::VALUE_REQUIRED, 'oauth, token or none')
            ->addOption('none-mode-user', null, InputOption::VALUE_REQUIRED, 'Back end user for auth mode "none" (loopback only)')
            ->addOption('lazy-mode', null, InputOption::VALUE_REQUIRED, 'on or off: list only base tools and find the others with tools_search')
            ->addOption('order-customer-data', null, InputOption::VALUE_REQUIRED, 'on or off: show names, addresses and notes of customers in Isotope orders')
            ->addOption('save', null, InputOption::VALUE_NONE, 'Save the configuration and open the endpoint')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $config = $this->configRepository->get();
        $changes = [];

        foreach (['backend-url' => 'backend_url', 'path' => 'path', 'none-mode-user' => 'none_mode_user'] as $option => $key) {
            if (null !== $input->getOption($option)) {
                $changes[$key] = (string) $input->getOption($option);
            }
        }

        if (null !== $input->getOption('auth-mode')) {
            $mode = AuthMode::tryFrom((string) $input->getOption('auth-mode'));

            if (null === $mode) {
                $io->error('Unknown auth mode. Use oauth, token or none.');

                return Command::FAILURE;
            }

            $changes['auth_mode'] = $mode->value;
        }

        foreach (['lazy-mode' => 'lazy_mode', 'order-customer-data' => 'order_customer_data'] as $option => $key) {
            if (null === $input->getOption($option)) {
                continue;
            }

            $switch = strtolower((string) $input->getOption($option));

            if (!\in_array($switch, ['on', 'off'], true)) {
                $io->error(\sprintf('Use --%1$s=on or --%1$s=off.', $option));

                return Command::FAILURE;
            }

            $changes[$key] = 'on' === $switch;
        }

        if ($input->getOption('save')) {
            $changes['configured'] = true;
        }

        if ([] !== $changes) {
            $oldPath = $config->path;

            try {
                $config = $config->with($changes);
            } catch (\InvalidArgumentException $e) {
                $io->error($e->getMessage());

                return Command::FAILURE;
            }

            if (!$input->getOption('save')) {
                $io->warning('Nothing was saved. Add --save to store the changes.');
            } else {
                $this->configRepository->save($config);
                $io->success('Configuration saved.');

                if ($oldPath !== $config->path) {
                    $io->note('The endpoint path changed. Run "contao-console cache:clear" in the prod environment.');
                }
            }
        }

        $rows = [];

        foreach ($config->toArray() as $key => $value) {
            $rows[] = [$key, \is_array($value) ? implode(', ', $value) : var_export($value, true)];
        }

        $io->table(['Setting', 'Value'], $rows);

        return Command::SUCCESS;
    }
}
