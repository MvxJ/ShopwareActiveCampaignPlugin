<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Lifecycle\Uninstall;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

/**
 * Removes the plugin's Flow Builder parts: flows on the ActiveCampaign webhook triggers (sequences
 * cascade) and the sequences of the ActiveCampaign actions in other flows (the administration can
 * not edit unknown actions; the flow executor already skips them, so the stored payload needs no
 * rebuild). Names are literals: the plugin's classes are not loaded during uninstall.
 */
final readonly class FlowCleaner implements UninstallCleanerInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function clean(UninstallContext $context): void
    {
        $this->connection->executeStatement(
            'DELETE FROM `flow` WHERE `event_name` LIKE \'mvx\_active\_campaign.contact.%\' OR `event_name` LIKE \'mvx\_active\_campaign.deal.%\'',
        );
        $this->connection->executeStatement('DELETE FROM `flow_sequence` WHERE `action_name` LIKE \'action.mvx\_active\_campaign.%\'');
    }

    public function getPriority(): int
    {
        return 0;
    }
}
