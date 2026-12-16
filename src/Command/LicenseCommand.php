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
use ThDsgn\ContaoMcpBundle\License\LicenseActionResult;
use ThDsgn\ContaoMcpBundle\License\LicenseManager;
use ThDsgn\ContaoMcpBundle\License\SignedLicenseGate;

#[AsCommand(name: 'contao:mcp:license', description: 'Shows the license state, starts the trial, activates a license key or renews the token.')]
final class LicenseCommand extends Command
{
    public function __construct(
        private readonly SignedLicenseGate $gate,
        private readonly LicenseManager $manager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::OPTIONAL, 'status, trial, activate or refresh', 'status')
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'E-mail address for the trial')
            ->addOption('accept-terms', null, InputOption::VALUE_NONE, 'Accept the terms and the privacy policy for the trial')
            ->addOption('key', null, InputOption::VALUE_REQUIRED, 'License key CMCP-XXXX-XXXX-XXXX-XXXX')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        switch ((string) $input->getArgument('action')) {
            case 'status':
                break;

            case 'trial':
                $email = (string) $input->getOption('email');

                if ('' === $email) {
                    $io->error('Pass the e-mail address with --email.');

                    return Command::FAILURE;
                }

                $accept = (bool) $input->getOption('accept-terms') || ($input->isInteractive() && $io->confirm('Do you accept the terms and the privacy policy of Contao MCP Pro?', false));

                if (!$this->report($io, $this->manager->startTrial($email, $accept))) {
                    return Command::FAILURE;
                }

                break;

            case 'activate':
                if (!$this->report($io, $this->manager->activate((string) $input->getOption('key')))) {
                    return Command::FAILURE;
                }

                break;

            case 'refresh':
                if (!$this->report($io, $this->manager->refresh(0))) {
                    return Command::FAILURE;
                }

                break;

            default:
                $io->error('Unknown action. Use status, trial, activate or refresh.');

                return Command::FAILURE;
        }

        $evaluation = $this->gate->evaluate();
        $token = $evaluation->token;

        $io->table([], [
            ['State', $evaluation->state],
            ['Tools active', $evaluation->active ? 'yes' : 'no'],
            ['Domain', $evaluation->domain ?? '–'],
            ['Licensed domain', $token->domain ?? '–'],
            ['License ID', $evaluation->licenseId ?? '–'],
            ['Plan', $token->plan ?? '–'],
            ['Valid until', null === $evaluation->validUntil() ? '–' : $evaluation->validUntil()->format('Y-m-d')],
            ['Days left', $evaluation->daysLeft ?? '–'],
            ['Token expires', null === $token ? '–' : date('Y-m-d H:i', $token->expiresAt)],
        ]);

        if (null !== $evaluation->message) {
            $evaluation->active ? $io->warning($evaluation->message) : $io->error($evaluation->message);
        }

        return Command::SUCCESS;
    }

    private function report(SymfonyStyle $io, LicenseActionResult $result): bool
    {
        if ($result->success) {
            $io->success(match ($result->code) {
                'trial_started' => 'The free trial has started.',
                'activated' => 'The license key is activated on this installation.',
                'refreshed' => 'The license token was renewed.',
                'not_licensed' => 'There is no license to renew.',
                default => 'Nothing to do.',
            });

            return true;
        }

        $io->error(trim(\sprintf('%s %s %s', $result->code, $result->serverMessage ?? '', $result->portalUrl ?? '')));

        return false;
    }
}
