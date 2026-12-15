<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Step;

use Mvx\ActiveCampaign\Api\Exception\RateLimitedException;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationRunStore;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationStatus;
use Mvx\ActiveCampaign\Log\LogCategory;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\Resync\ConnectionResyncer;
use Mvx\ActiveCampaign\Sync\Resync\ResyncTrigger;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Runs one page of a migration run on the bulk lane and queues the next one, so the run never
 * blocks a worker and live changes keep flowing. The position is saved after every page: a run that
 * stopped (worker crash, deploy) continues where it was with MigrationManager::resume(); a page that
 * is processed twice writes the same report lines and sync state rows.
 *
 * Requests go through the account rate limiter like every other request; when it is exhausted the
 * step is queued again after the wait. $pageDelayMs keeps the run at a fraction of the account's
 * rate (one request per page).
 */
#[AsMessageHandler]
final readonly class MigrationStepHandler
{
    public function __construct(
        private MigrationRunStore $runs,
        private DryRunStep $dryRun,
        private ApplyStep $apply,
        private ConnectionClientProvider $clients,
        private SyncDispatcher $dispatcher,
        private ConnectionResyncer $resyncer,
        private LockFactory $locks,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
        #[Autowire(param: 'mvx_active_campaign.migration.page_delay_ms')]
        private int $pageDelayMs = 500,
    ) {
    }

    public function __invoke(MigrationStepMessage $message): void
    {
        $this->step($message->runId, true);
    }

    /**
     * @return bool whether the run has more pages
     */
    public function step(string $runId, bool $queueNext = false): bool
    {
        $lock = $this->locks->createLock('mvx_active_campaign.migration.' . $runId, 300.0);
        if (!$lock->acquire()) {
            // another worker is on this run
            return false;
        }

        try {
            $run = $this->runs->find($runId);
            if ($run === null || !$run->status->isActive()) {
                return false;
            }
            $now = new \DateTimeImmutable();
            try {
                $position = $run->status === MigrationStatus::DryRun
                    ? $this->dryRun->run($run, $this->clients->forConnection($run->connectionId), $now)
                    : $this->apply->run($run, $now);
            } catch (RateLimitedException $error) {
                if ($queueNext) {
                    $this->dispatcher->dispatch(new MigrationStepMessage($runId), max(1, $error->retryAfterSeconds()) * 1000);
                }

                return true;
            } catch (\Throwable $error) {
                $this->runs->fail($runId, $error->getMessage(), $now);
                $this->logger->error('ActiveCampaign migration run failed: {message}', ['message' => $error->getMessage(), 'runId' => $runId, 'exception' => $error]);

                return false;
            }

            $this->runs->advance($runId, $position['phase'], $position['cursor'], $position['counts'], $now);
            if ($position['phase'] === null) {
                $this->finish($run->status, $runId, $run->connectionId, $run->options['startSync'] ?? true, $now);

                return false;
            }
        } finally {
            $lock->release();
        }

        if ($queueNext) {
            $this->dispatcher->dispatch(new MigrationStepMessage($runId), $this->pageDelayMs);
        }

        return true;
    }

    private function finish(MigrationStatus $status, string $runId, string $connectionId, mixed $startSync, \DateTimeImmutable $now): void
    {
        if ($status === MigrationStatus::DryRun) {
            $this->runs->transition($runId, MigrationStatus::Reviewed, null, $now);

            return;
        }

        $syncRunId = $startSync === false ? null : $this->resyncer->start($connectionId, null, [], false, ResyncTrigger::Migration);
        $this->runs->transition($runId, MigrationStatus::Done, null, $now, ['syncRunId' => $syncRunId]);
        $this->logger->info('ActiveCampaign migration applied', [
            'audit' => true,
            'category' => LogCategory::Admin->value,
            'code' => 'migration_applied',
            'connectionId' => $connectionId,
            'runId' => $runId,
        ]);
    }
}
