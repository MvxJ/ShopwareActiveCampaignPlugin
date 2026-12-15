<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Sync\Engine\FailedSyncRetrier;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Mvx\ActiveCampaign\Sync\State\SyncStateStore;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Manual retry of failed records (same as "Retry failed" in the administration).
 */
#[AsCommand(name: 'mvx-active-campaign:sync:retry-failed', description: 'Queues the failed records of the connections again')]
final class SyncRetryFailedCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
        private readonly FailedSyncRetrier $retrier,
        private readonly SyncStateStore $store,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('connection', 'c', InputOption::VALUE_REQUIRED, 'Connection ID (default: every active connection)')
            ->addOption('entity', null, InputOption::VALUE_REQUIRED, 'Only records of this entity: ' . implode(', ', array_map(static fn (SyncEntity $entity): string => $entity->value, SyncEntity::cases())))
            ->addOption('include-given-up', null, InputOption::VALUE_NONE, 'Also records that are no longer retried automatically (attempts start again)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only count the records that would be queued');
        OutputFormat::configure($this);
        $this->setHelp(<<<'HELP'
            Queues failed records on the live lane now instead of waiting for their next retry; a worker
            sends them. Given-up records (validation errors, too many attempts) only with
            <info>--include-given-up</info>.

              <info>%command.full_name%</info>
              <info>%command.full_name% --connection=0190c0ffee... --entity=order --include-given-up</info>
              <info>%command.full_name% --dry-run --format=json</info>

            Exit codes: 0 done, 2 invalid options.
            HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $json = OutputFormat::isJson($input);
        $ids = ConnectionOption::ids($input, $this->connection);
        $entityOption = $input->getOption('entity');
        $entity = \is_string($entityOption) ? SyncEntity::tryFrom($entityOption) : null;
        if ($json === null || $ids === null || ($entityOption !== null && $entity === null)) {
            $io->getErrorStyle()->error('Use a valid --connection ID, --entity and --format=table|json.');

            return self::INVALID;
        }

        $dryRun = (bool) $input->getOption('dry-run');
        $includeGivenUp = (bool) $input->getOption('include-given-up');
        $now = $this->clock->now();
        $rows = [];
        foreach ($ids as $id) {
            $rows[] = [
                'connectionId' => $id,
                $dryRun ? 'failed' : 'requeued' => $dryRun
                    ? $this->store->countFailed($id, $entity, $includeGivenUp)
                    : $this->retrier->retry($id, $entity, $includeGivenUp, $now),
            ];
        }

        if ($json) {
            OutputFormat::writeJson($output, ['dryRun' => $dryRun, 'connections' => $rows]);
        } elseif ($rows === []) {
            $io->note('No active connection.');
        } else {
            $io->table(['Connection', $dryRun ? 'Would queue' : 'Queued'], array_map(static fn (array $row): array => array_values($row), $rows));
        }

        return self::SUCCESS;
    }
}
