<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Config\ModuleConfig;
use Mvx\ActiveCampaign\Connection\ConnectionModuleGate;
use Mvx\ActiveCampaign\Connection\ConnectionResolver;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Sync\Payload\BuiltPayload;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Shopware\Core\Framework\Context;

/**
 * Checks right before sending that a record may still go to the connection: the module is enabled
 * for its sales channel and the channel still belongs to this connection (no leak after the channel
 * was assigned to another account).
 */
final readonly class SyncGate
{
    public function __construct(
        private ModuleConfig $moduleConfig,
        private ConnectionResolver $resolver,
    ) {
    }

    public function check(BuiltPayload $payload, ?Module $module, ConnectionEntity $connection, Context $context): ?SkipReason
    {
        if ($module === null) {
            return new SkipReason(SkipReason::NO_BUILDER);
        }

        if (!$this->moduleConfig->isEnabled($module, $payload->salesChannelId) || !ConnectionModuleGate::allows($connection, $module)) {
            return new SkipReason(SkipReason::MODULE_DISABLED);
        }

        if ($payload->salesChannelId !== null
            && $this->resolver->forSalesChannel($payload->salesChannelId, $context)?->getId() !== $connection->getId()) {
            return new SkipReason(SkipReason::CHANNEL_REASSIGNED);
        }

        return null;
    }
}
