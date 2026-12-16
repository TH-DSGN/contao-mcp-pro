<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\RegistrationWindow;

#[AsCommand(name: 'contao:mcp:oauth:registration', description: 'Opens or closes the window for dynamic OAuth client registration.')]
final class OAuthRegistrationCommand extends Command
{
    public function __construct(private readonly RegistrationWindow $registrationWindow)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::OPTIONAL, 'open, close or status', 'status')
            ->addOption('minutes', 'm', InputOption::VALUE_REQUIRED, 'How long the window stays open (1 to 60)', (string) RegistrationWindow::DEFAULT_MINUTES)
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        switch ($input->getArgument('action')) {
            case 'open':
                $until = $this->registrationWindow->open((int) $input->getOption('minutes'));
                $io->success(\sprintf('Client registration is open until %s.', date('Y-m-d H:i:s', $until)));
                break;

            case 'close':
                $this->registrationWindow->close();
                $io->success('Client registration is closed.');
                break;

            case 'status':
                $io->writeln($this->registrationWindow->isOpen() ? \sprintf('Open until %s.', date('Y-m-d H:i:s', $this->registrationWindow->getOpenUntil())) : 'Closed.');
                break;

            default:
                $io->error('Unknown action. Use open, close or status.');

                return Command::INVALID;
        }

        return Command::SUCCESS;
    }
}
