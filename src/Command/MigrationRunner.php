<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Command;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationRun;
use Mvx\ActiveCampaign\IntegrationMigration\Run\MigrationRunStore;
use Mvx\ActiveCampaign\IntegrationMigration\Step\MigrationStepHandler;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Shared by the migration commands: the one connection of --connection (or the only active one) and
 * the in-process processing of a run (--run-now, without a worker).
 */
final readonly class MigrationRunner
{
    public function __construct(
        private Connection $connection,
        private MigrationStepHandler $handler,
        private MigrationRunStore $runs,
    ) {
    }

    public function connectionId(InputInterface $input): ?string
    {
        $ids = ConnectionOption::ids($input, $this->connection);

        return $ids !== null && \count($ids) === 1 ? $ids[0] : null;
    }

    /**
     * Processes the pages of the run in this process until it is done, failed or reviewed.
     */
    public function runNow(string $runId, ?SymfonyStyle $io): ?MigrationRun
    {
        $pages = 0;
        while ($this->handler->step($runId)) {
            ++$pages;
            if ($io !== null && $pages % 10 === 0) {
                $io->text(\sprintf('%d pages processed (%s)', $pages, $this->runs->find($runId)?->phase->value ?? '-'));
            }
        }

        return $this->runs->find($runId);
    }
}
