<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Mvx\ActiveCampaign\Connection\Entity\ContactDeleteMode;
use Mvx\ActiveCampaign\Privacy\Erasure\CustomerEraser;
use Mvx\ActiveCampaign\Privacy\Erasure\ErasureSource;
use Mvx\ActiveCampaign\Privacy\Erasure\SubjectResolver;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'mvx-active-campaign:privacy:erase', description: 'Erases the ActiveCampaign data of an e-mail address (delete, anonymize or keep the remote contact)')]
final class PrivacyEraseCommand extends Command
{
    public function __construct(
        private readonly SubjectResolver $subjects,
        private readonly CustomerEraser $eraser,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'E-mail address of the person')
            ->addOption('mode', null, InputOption::VALUE_REQUIRED, 'delete, anonymize or keep (local data only)', ContactDeleteMode::Delete->value)
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Do not ask for confirmation')
            ->setHelp(<<<'HELP'
                Erases the person in every connection: removes or anonymises the ActiveCampaign contact
                (queued) and deletes the plugin's local data of the address. Not reversible; asks for
                confirmation unless <info>--force</info> or <info>--no-interaction</info> is given.

                  <info>%command.full_name% --email=jane@example.com</info>
                  <info>%command.full_name% --email=jane@example.com --mode=anonymize --force</info>

                Exit codes: 0 erased, 1 aborted, 2 invalid options.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = $input->getOption('email');
        $mode = ContactDeleteMode::tryFrom(\is_string($input->getOption('mode')) ? $input->getOption('mode') : '');
        if (!\is_string($email) || filter_var(trim($email), \FILTER_VALIDATE_EMAIL) === false || $mode === null) {
            $io->error('Pass --email=<address> and --mode=delete|anonymize|keep.');

            return self::INVALID;
        }

        if (!Confirmation::confirmed($input, $io, \sprintf('Erase the ActiveCampaign data of %s (mode %s)? This cannot be undone.', trim($email), $mode->value), (bool) $input->getOption('force'))) {
            return self::FAILURE;
        }

        $result = $this->eraser->erase($this->subjects->forEmail($email), $mode, ErasureSource::Cli);
        $io->success(\sprintf('Erased (%s) in %d connection(s).', $result['mode'], $result['connections']));
        $rows = [];
        foreach ($result['queued'] as $step => $count) {
            $rows[] = ['queued: ' . $step, $count];
        }
        foreach ($result['local'] as $table => $count) {
            $rows[] = ['local: ' . $table, $count];
        }
        $io->table(['Step', 'Count'], $rows);

        return self::SUCCESS;
    }
}
