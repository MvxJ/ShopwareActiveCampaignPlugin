<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Sync\Resync\ConnectionResyncer;
use Mvx\ActiveCampaign\Sync\Resync\ResyncTrigger;
use Mvx\ActiveCampaign\Sync\Resync\SyncRunStore;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Full synchronisation of connections: starts the same resync run as the Sync tab of the connection.
 */
#[AsCommand(name: 'mvx-active-campaign:sync:full', description: 'Starts a full synchronisation (resync run) of the connections')]
final class SyncFullCommand extends Command
{
    private const POLL_SECONDS = 2;

    public function __construct(
        private readonly Connection $connection,
        private readonly ConnectionResolver $resolver,
        private readonly ConnectionResyncer $resyncer,
        private readonly SyncRunStore $runs,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('connection', 'c', InputOption::VALUE_REQUIRED, 'Connection ID (default: every active connection)')
            ->addOption('sales-channel', 's', InputOption::VALUE_REQUIRED, 'Only the records of this sales channel (and its connection)')
            ->addOption('type', 't', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Remote type, repeatable: ' . implode(', ', array_map(static fn (RemoteType $type): string => $type->value, RemoteType::cases())) . ' (default: all)')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Send everything again (forgets the sent payloads); asks for confirmation unless -n')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only show what would be synchronised')
            ->addOption('wait', null, InputOption::VALUE_NONE, 'Wait until the runs are done (needs a running worker)')
            ->addOption('timeout', null, InputOption::VALUE_REQUIRED, 'Seconds to wait with --wait', '3600');
        OutputFormat::configure($this);
        $this->setHelp(<<<'HELP'
            Walks the records of the connection's sales channels on the bulk lane and queues every record
            whose payload changed. Unchanged records send nothing, unless <info>--force</info> is given. A worker
            consuming <comment>activecampaign_bulk</comment> does the work; <info>--wait</info> shows the progress and fails
            when a run fails or the timeout passes.

              <info>%command.full_name%</info>
              <info>%command.full_name% --sales-channel=98432def39fc4624b33213a56b8c944d --type=contact --type=ecom_customer</info>
              <info>%command.full_name% --connection=0190c0ffee... --force --no-interaction</info>
              <info>%command.full_name% --dry-run --format=json</info>

            Exit codes: 0 started (or done with --wait), 1 a connection is missing, a run failed or timed
            out, or the confirmation was declined, 2 invalid options.
            HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $json = OutputFormat::isJson($input);
        $ids = ConnectionOption::ids($input, $this->connection);
        $salesChannelId = $input->getOption('sales-channel');
        $timeout = $input->getOption('timeout');
        $types = [];
        foreach ((array) $input->getOption('type') as $value) {
            $type = \is_string($value) ? RemoteType::tryFrom($value) : null;
            if ($type === null) {
                $io->getErrorStyle()->error(\sprintf('Unknown --type "%s".', \is_scalar($value) ? $value : ''));

                return self::INVALID;
            }
            $types[] = $type;
        }
        if ($json === null || $ids === null || !\is_string($timeout) || !ctype_digit($timeout)
            || ($salesChannelId !== null && (!\is_string($salesChannelId) || !Uuid::isValid($salesChannelId)))) {
            $io->getErrorStyle()->error('Use a valid --connection and --sales-channel ID, a number for --timeout and --format=table|json.');

            return self::INVALID;
        }

        $context = Context::createCLIContext();
        if (\is_string($salesChannelId)) {
            $salesChannelId = strtolower($salesChannelId);
            $channelConnection = $this->resolver->forSalesChannel($salesChannelId, $context);
            if ($channelConnection === null || ($input->getOption('connection') !== null && $ids !== [$channelConnection->getId()])) {
                $io->getErrorStyle()->error('No usable connection is assigned to the sales channel, or it is not the given --connection.');

                return self::INVALID;
            }
            $ids = [$channelConnection->getId()];
        }

        $resolved = $this->resyncer->resolveTypes($types);
        $force = (bool) $input->getOption('force');
        $dryRun = (bool) $input->getOption('dry-run');
        if ($force && !$dryRun && !Confirmation::confirmed($input, $io, 'Send every record again (forget the sent payloads)?', false)) {
            return self::FAILURE;
        }

        $rows = [];
        $failed = false;
        foreach ($ids as $id) {
            $connection = $this->resolver->get($id, $context);
            if ($connection === null) {
                $rows[] = ['connectionId' => $id, 'name' => null, 'salesChannelId' => $salesChannelId, 'types' => [], 'runId' => null, 'result' => 'missing'];
                $failed = true;

                continue;
            }
            $row = [
                'connectionId' => $id,
                'name' => $connection->getName(),
                'salesChannelId' => $salesChannelId,
                'types' => array_map(static fn (RemoteType $type): string => $type->value, $resolved),
                'runId' => null,
                'result' => $resolved === [] ? 'nothing to sync' : 'queued',
            ];
            if ($dryRun) {
                $row['result'] = $resolved === [] ? 'nothing to sync' : ($this->runs->hasActive($id, $salesChannelId) ? 'would start (a run is already active)' : 'would start');
            } elseif ($resolved !== []) {
                $row['runId'] = $this->resyncer->start($id, $salesChannelId, $resolved, $force, ResyncTrigger::Manual);
                $row['result'] = $row['runId'] === null ? 'nothing to sync' : 'queued';
            }
            $rows[] = $row;
        }

        $runIds = array_values(array_filter(array_column($rows, 'runId'), 'is_string'));
        if ($input->getOption('wait') && !$dryRun && $runIds !== []) {
            $failed = !$this->wait($runIds, (int) $timeout, $json ? null : $io) || $failed;
            foreach ($rows as $index => $row) {
                $run = \is_string($row['runId']) ? $this->runs->find($row['runId']) : null;
                if ($run !== null) {
                    $rows[$index]['result'] = \is_string($run['status']) ? $run['status'] : $row['result'];
                    $rows[$index]['error'] = $run['error'];
                }
            }
        }

        if ($json) {
            OutputFormat::writeJson($output, ['dryRun' => $dryRun, 'force' => $force, 'connections' => $rows]);
        } elseif ($rows === []) {
            $io->note('No active connection.');
        } else {
            $io->table(['Connection', 'ID', 'Sales channel', 'Types', 'Run', 'Result'], array_map(
                static fn (array $row): array => [$row['name'] ?? '-', $row['connectionId'], $row['salesChannelId'] ?? 'all', implode(', ', $row['types']), $row['runId'] ?? '-', $row['result']],
                $rows,
            ));
            if (!$dryRun && $runIds !== [] && !$input->getOption('wait')) {
                $io->text('A worker consuming activecampaign_bulk processes the runs; follow them with mvx-active-campaign:status.');
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param list<string> $runIds
     *
     * @return bool whether every run finished without error in time
     */
    private function wait(array $runIds, int $timeout, ?SymfonyStyle $io): bool
    {
        $deadline = time() + $timeout;
        $progress = $io?->createProgressBar();
        $progress?->start();
        while (true) {
            $total = 0;
            $processed = 0;
            $open = 0;
            $failed = false;
            foreach ($runIds as $runId) {
                $run = $this->runs->find($runId);
                $total += \is_int($run['total'] ?? null) ? $run['total'] : 0;
                $processed += \is_int($run['processed'] ?? null) ? $run['processed'] : 0;
                $status = $run['status'] ?? SyncRunStore::STATUS_FAILED;
                $open += \in_array($status, [SyncRunStore::STATUS_QUEUED, SyncRunStore::STATUS_RUNNING], true) ? 1 : 0;
                $failed = $failed || $status === SyncRunStore::STATUS_FAILED;
            }
            $progress?->setMaxSteps(max($total, 1));
            $progress?->setProgress(min($processed, max($total, 1)));
            if ($open === 0 || time() >= $deadline) {
                $progress?->finish();
                $io?->newLine(2);
                if ($open > 0) {
                    $io?->error(\sprintf('Timed out after %d seconds; the runs continue in the background.', $timeout));
                }

                return $open === 0 && !$failed;
            }
            sleep(self::POLL_SECONDS);
        }
    }
}
