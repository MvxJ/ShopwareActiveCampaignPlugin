<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Mvx\ActiveCampaign\IntegrationMigration\Export\MigrationReportExporter;
use Mvx\ActiveCampaign\IntegrationMigration\MigrationException;
use Mvx\ActiveCampaign\IntegrationMigration\MigrationManager;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationItemStore;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationRunStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Shows the migration runs of a connection, or the report of one run as table, JSON or CSV.
 */
#[AsCommand(name: 'mvx-active-campaign:migration:report', description: 'Shows or exports the report of a migration run')]
final class MigrationReportCommand extends Command
{
    public function __construct(
        private readonly MigrationManager $manager,
        private readonly MigrationRunner $runner,
        private readonly MigrationRunStore $runs,
        private readonly MigrationItemStore $items,
        private readonly MigrationReportExporter $exporter,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('connection', 'c', InputOption::VALUE_REQUIRED, 'Connection ID (default: the only active connection)')
            ->addOption('run', 'r', InputOption::VALUE_REQUIRED, 'ID of the run (default: list the runs)')
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: table, json or csv', 'table');
        $this->setHelp(<<<'HELP'
            Without <info>--run</info> the latest runs of the connection are listed. With a run, the totals are
            shown (table) or every report line is written to stdout (json, csv).

              <info>%command.full_name%</info>
              <info>%command.full_name% --run=0190c0ffee... --format=csv > migration.csv</info>

            Exit codes: 0 done, 1 the run was not found, 2 invalid options.
            HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $format = $input->getOption('format');
        $connectionId = $this->runner->connectionId($input);
        $runId = $input->getOption('run');
        if (!\in_array($format, ['table', 'json', 'csv'], true) || $connectionId === null || ($runId !== null && !\is_string($runId))) {
            $io->getErrorStyle()->error('Use one valid --connection and --format=table|json|csv.');

            return self::INVALID;
        }

        if ($runId === null) {
            $runs = array_map(static fn ($run): array => $run->toArray(), $this->runs->latest($connectionId));
            if ($format === 'table') {
                $io->table(['Run', 'Mode', 'Status', 'Phase', 'Created'], array_map(
                    static fn (array $run): array => [$run['id'], $run['mode'], $run['status'], $run['phase'] ?? '-', $run['createdAt']],
                    $runs,
                ));
            } else {
                OutputFormat::writeJson($output, $runs);
            }

            return self::SUCCESS;
        }

        try {
            $run = $this->manager->run($connectionId, $runId);
        } catch (MigrationException $error) {
            $io->getErrorStyle()->error($error->getMessage());

            return self::FAILURE;
        }

        if ($format === 'table') {
            $io->definitionList(['Run' => $run->id], ['Mode' => $run->mode->value], ['Status' => $run->status->value], ['Error' => $run->error ?? '-']);
            $rows = [];
            foreach ($this->items->counts($run->id) as $kind => $outcomes) {
                foreach ($outcomes as $outcome => $count) {
                    $rows[] = [$kind, $outcome, $count];
                }
            }
            $io->table(['Kind', 'Outcome', 'Lines'], $rows);
            if (\is_array($run->counts['totals'] ?? null)) {
                $io->text('Totals (contacts and orders): ' . json_encode($run->counts['totals']));
            }

            return self::SUCCESS;
        }

        foreach ($format === 'csv' ? $this->exporter->csv($run) : $this->exporter->json($run) as $chunk) {
            $output->write($chunk, false, OutputInterface::OUTPUT_RAW);
        }

        return self::SUCCESS;
    }
}
