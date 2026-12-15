<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Step;

use Mvx\ActiveCampaign\Sync\Queue\BulkLaneMessageInterface;

/**
 * Processes the next page of a migration run; the position is kept in the run, so the message only
 * carries its id.
 */
final readonly class MigrationStepMessage implements BulkLaneMessageInterface
{
    public function __construct(
        public string $runId,
    ) {
    }
}
