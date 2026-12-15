<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration;

use Mvx\ActiveCampaign\Api\Exception\ActiveCampaignApiException;
use Mvx\ActiveCampaign\Connection\ConnectionClientProvider;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Credentials\ConnectionUnavailableException;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\IntegrationMigration\Detect\IntegrationDetector;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationMode;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationPhase;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationRun;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationRunStore;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationStatus;
use Mvx\ActiveCampaign\IntegrationMigration\Step\MigrationStepMessage;
use Mvx\ActiveCampaign\Log\LogCategory;
use Mvx\ActiveCampaign\Sync\Queue\SyncDispatcher;
use Mvx\ActiveCampaign\Sync\Resync\SyncRunStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Entry point of the migration from another integration (administration and CLI):
 *
 *  1. detect(): what other integrations left in the account (read only);
 *  2. startDryRun(): a run in the chosen mode that writes the report only;
 *  3. apply(): links the matched records, only for a finished dry run younger than 24 hours, never
 *     while a full synchronisation of the connection runs;
 *  4. resume(): queues the next page of a run that stopped.
 *
 * Nothing is deleted or changed in ActiveCampaign by the migration itself; the next sync updates
 * the linked records.
 */
final readonly class MigrationManager
{
    public function __construct(
        private ConnectionResolver $resolver,
        private ConnectionClientProvider $clients,
        private IntegrationDetector $detector,
        private MigrationRunStore $runs,
        private SyncRunStore $syncRuns,
        private SyncDispatcher $dispatcher,
        #[Autowire(service: 'monolog.logger.activecampaign')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws MigrationException|ActiveCampaignApiException
     *
     * @return array<string, mixed>
     */
    public function detect(string $connectionId): array
    {
        $connection = $this->connection($connectionId);
        try {
            $client = $this->clients->forConnection($connection->getId());
        } catch (ConnectionUnavailableException) {
            throw MigrationException::connectionNotFound();
        }

        return $this->detector->detect($client, $connection->getId(), $connection->getDeepDataConnectionId(), new \DateTimeImmutable());
    }

    /**
     * @param list<int>|null $fields ids of detected fields to map (null: every field with a source)
     *
     * @throws MigrationException|ActiveCampaignApiException
     */
    public function startDryRun(string $connectionId, MigrationMode $mode, ?int $legacyConnectionId, ?array $fields = null, bool $startSync = true): MigrationRun
    {
        $connection = $this->connection($connectionId);
        if ($this->runs->findActive($connection->getId()) !== null) {
            throw MigrationException::alreadyRunning();
        }
        $detected = $this->detect($connection->getId());
        $candidates = array_column(\is_array($detected['connections']) ? $detected['connections'] : [], 'id');
        if ($mode->needsLegacyConnection() && ($legacyConnectionId === null || !\in_array($legacyConnectionId, $candidates, true))) {
            throw MigrationException::legacyConnectionRequired();
        }
        $options = ['startSync' => $startSync];
        if ($fields !== null) {
            $options['fields'] = array_values(array_unique($fields));
        }

        $run = $this->runs->create($connection->getId(), $mode, $mode->needsLegacyConnection() ? $legacyConnectionId : null, $detected, $options, new \DateTimeImmutable());
        $this->dispatcher->dispatch(new MigrationStepMessage($run->id));
        $this->audit('migration_dry_run', $run);

        return $run;
    }

    /**
     * @param bool|null $startSync start a synchronisation of the connection when done (null: the choice of the dry run)
     *
     * @throws MigrationException
     */
    public function apply(string $connectionId, string $runId, ?bool $startSync = null): MigrationRun
    {
        $connection = $this->connection($connectionId);
        $run = $this->run($connection->getId(), $runId);
        if (!$run->canApply(new \DateTimeImmutable())) {
            throw MigrationException::notReviewed();
        }
        if ($this->runs->findActive($connection->getId()) !== null) {
            throw MigrationException::alreadyRunning();
        }
        if ($this->syncRuns->hasActive($connection->getId(), null)) {
            throw MigrationException::resyncActive();
        }
        $options = $startSync === null ? [] : ['startSync' => $startSync];

        $this->runs->transition($run->id, MigrationStatus::Applying, MigrationPhase::ApplyConnection, new \DateTimeImmutable(), $options);
        $this->dispatcher->dispatch(new MigrationStepMessage($run->id));
        $this->audit('migration_apply', $run);

        return $this->run($connection->getId(), $run->id);
    }

    /**
     * @throws MigrationException
     */
    public function resume(string $connectionId, string $runId): MigrationRun
    {
        $run = $this->run(strtolower($connectionId), $runId);
        if (!$run->status->isActive()) {
            throw MigrationException::notResumable();
        }
        $this->dispatcher->dispatch(new MigrationStepMessage($run->id));

        return $run;
    }

    /**
     * @throws MigrationException
     */
    public function run(string $connectionId, string $runId): MigrationRun
    {
        $run = $this->runs->find(strtolower($runId));
        if ($run === null || $run->connectionId !== strtolower($connectionId)) {
            throw MigrationException::runNotFound();
        }

        return $run;
    }

    private function connection(string $connectionId): ConnectionEntity
    {
        $connection = $this->resolver->get(strtolower($connectionId), Context::createCLIContext());
        if ($connection === null || !ConnectionResolver::isUsable($connection)) {
            throw MigrationException::connectionNotFound();
        }

        return $connection;
    }

    private function audit(string $code, MigrationRun $run): void
    {
        $this->logger->info('ActiveCampaign migration: ' . $code, [
            'audit' => true,
            'category' => LogCategory::Admin->value,
            'code' => $code,
            'connectionId' => $run->connectionId,
            'runId' => $run->id,
            'mode' => $run->mode->value,
            'legacyConnectionId' => $run->legacyConnectionId,
        ]);
    }
}
