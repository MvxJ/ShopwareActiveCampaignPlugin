<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\IntegrationMigration\MigrationException;
use Mvx\ActiveCampaign\IntegrationMigration\MigrationManager;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationMode;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationStatus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Starts the dry run of a migration from another integration: the report, without any change.
 */
#[AsCommand(name: 'mvx-active-campaign:migration:dry-run', description: 'Starts the dry run of a migration from another integration')]
final class MigrationDryRunCommand extends Command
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
            ->addOption('mode', 'm', InputOption::VALUE_REQUIRED, 'adopt, parallel or contacts_only', MigrationMode::Adopt->value)
            ->addOption('deep-data-connection', 'd', InputOption::VALUE_REQUIRED, 'ID of the DeepData connection of the previous integration (see migration:detect)')
            ->addOption('field', 'f', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'ID of a detected field to map, repeatable (default: every field with a proposed source)')
            ->addOption('no-sync', null, InputOption::VALUE_NONE, 'Do not start a synchronisation after the apply')
            ->addOption('run-now', null, InputOption::VALUE_NONE, 'Process the run in this process instead of the worker');
        OutputFormat::configure($this);
        $this->setHelp(<<<'HELP'
            Reads the contacts, e-commerce customers and orders of the previous integration and writes the
            report (matched, new, conflict, only in ActiveCampaign). Nothing is changed in ActiveCampaign or
            in the shop. Apply the result with <info>mvx-active-campaign:migration:apply</info> within 24 hours.

              <info>%command.full_name% --mode=adopt --deep-data-connection=3 --run-now</info>
              <info>%command.full_name% --mode=contacts_only --format=json</info>

            Exit codes: 0 started (or reviewed with --run-now), 1 the run cannot start or failed, 2 invalid options.
            HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $json = OutputFormat::isJson($input);
        $connectionId = $this->runner->connectionId($input);
        $mode = MigrationMode::tryFrom(\is_string($input->getOption('mode')) ? $input->getOption('mode') : '');
        $legacy = $input->getOption('deep-data-connection');
        $fields = (array) $input->getOption('field');
        if ($json === null || $connectionId === null || $mode === null || ($legacy !== null && (!\is_string($legacy) || !ctype_digit($legacy)))
            || array_filter($fields, static fn (mixed $field): bool => !\is_string($field) || !ctype_digit($field)) !== []) {
            $io->getErrorStyle()->error('Use one valid --connection, --mode=adopt|parallel|contacts_only, numeric --deep-data-connection and --field IDs and --format=table|json.');

            return self::INVALID;
        }

        try {
            $run = $this->manager->startDryRun($connectionId, $mode, $legacy === null ? null : (int) $legacy, $fields === [] ? null : array_values(array_map(static fn (mixed $field): int => \is_string($field) ? (int) $field : 0, $fields)), !$input->getOption('no-sync'));
        } catch (MigrationException|ActiveCampaignApiException $error) {
            $io->getErrorStyle()->error($error->getMessage());

            return self::FAILURE;
        }
        if ($input->getOption('run-now')) {
            $run = $this->runner->runNow($run->id, $json ? null : $io) ?? $run;
        }

        if ($json) {
            OutputFormat::writeJson($output, $run->toArray());
        } else {
            $io->definitionList(['Run' => $run->id], ['Status' => $run->status->value], ['Mode' => $run->mode->value]);
            $totals = \is_array($run->counts['totals'] ?? null) ? $run->counts['totals'] : [];
            if ($totals !== []) {
                $io->table(array_keys($totals), [array_values($totals)]);
            }
            $io->text($run->status === MigrationStatus::Reviewed
                ? 'Review the report with mvx-active-campaign:migration:report, then apply it with mvx-active-campaign:migration:apply.'
                : 'A worker consuming activecampaign_bulk processes the dry run; follow it with mvx-active-campaign:migration:report.');
        }

        return $run->status === MigrationStatus::Failed ? self::FAILURE : self::SUCCESS;
    }
}
