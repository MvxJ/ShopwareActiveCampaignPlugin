<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Mvx\ActiveCampaign\IntegrationMigration\MigrationException;
use Mvx\ActiveCampaign\IntegrationMigration\MigrationManager;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationStatus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Applies a reviewed dry run, or resumes a run that stopped.
 */
#[AsCommand(name: 'mvx-active-campaign:migration:apply', description: 'Applies the dry run of a migration from another integration')]
final class MigrationApplyCommand extends Command
{
    public function __construct(
        private readonly MigrationManager $manager,
        private readonly MigrationRunner $runner,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('connection', 'c', InputOption::VALUE_REQUIRED, 'Connection ID (default: the only active connection)')
            ->addOption('run', 'r', InputOption::VALUE_REQUIRED, 'ID of the dry run to apply')
            ->addOption('resume', null, InputOption::VALUE_NONE, 'Continue a dry run or an apply that stopped (worker crash, deploy)')
            ->addOption('no-sync', null, InputOption::VALUE_NONE, 'Do not start a synchronisation of the connection when done')
            ->addOption('run-now', null, InputOption::VALUE_NONE, 'Process the run in this process instead of the worker');
        OutputFormat::configure($this);
        $this->setHelp(<<<'HELP'
            Links the matched records of a finished dry run (younger than 24 hours) with the objects in
            ActiveCampaign, adopts the DeepData connection of the previous integration (mode adopt) and maps
            the accepted fields. Nothing is deleted or changed in ActiveCampaign; the synchronisation that
            starts afterwards updates the linked records. Switch the previous integration off first. Asks
            for confirmation unless -n.

              <info>%command.full_name% --run=0190c0ffee... --run-now</info>
              <info>%command.full_name% --run=0190c0ffee... --resume</info>

            Exit codes: 0 started (or done with --run-now), 1 the run cannot be applied, failed or the
            confirmation was declined, 2 invalid options.
            HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $json = OutputFormat::isJson($input);
        $connectionId = $this->runner->connectionId($input);
        $runId = $input->getOption('run');
        if ($json === null || $connectionId === null || !\is_string($runId) || $runId === '') {
            $io->getErrorStyle()->error('Use one valid --connection, a --run ID and --format=table|json.');

            return self::INVALID;
        }

        try {
            if ($input->getOption('resume')) {
                $run = $this->manager->resume($connectionId, $runId);
            } else {
                if (!Confirmation::confirmed($input, $io, 'Switch the previous integration off first. Apply the migration now?', false)) {
                    return self::FAILURE;
                }
                $run = $this->manager->apply($connectionId, $runId, $input->getOption('no-sync') ? false : null);
            }
        } catch (MigrationException $error) {
            $io->getErrorStyle()->error($error->getMessage());

            return self::FAILURE;
        }
        if ($input->getOption('run-now')) {
            $run = $this->runner->runNow($run->id, $json ? null : $io) ?? $run;
        }

        if ($json) {
            OutputFormat::writeJson($output, $run->toArray());
        } else {
            $io->definitionList(['Run' => $run->id], ['Status' => $run->status->value], ['Phase' => $run->phase->value ?? '-']);
            $applied = \is_array($run->counts['applied'] ?? null) ? $run->counts['applied'] : [];
            if ($applied !== []) {
                $io->text('Applied: ' . json_encode($applied, \JSON_UNESCAPED_SLASHES));
            }
        }

        return $run->status === MigrationStatus::Failed ? self::FAILURE : self::SUCCESS;
    }
}
