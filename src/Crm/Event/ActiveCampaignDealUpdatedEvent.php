<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Event;

use Shopware\Core\Framework\Context;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * A deal changed in ActiveCampaign (webhook deal_update), in the queue worker. $orderId is the
 * Shopware order of a deal the plugin created, else null. The plugin changes no order state; this
 * is an extension point (stage and status as ActiveCampaign sends them, @todo sandbox the keys).
 */
final class ActiveCampaignDealUpdatedEvent extends Event
{
    public function __construct(
        public readonly string $connectionId,
        public readonly string $dealId,
        public readonly ?string $orderId,
        public readonly ?string $stageId,
        public readonly ?string $pipelineId,
        public readonly ?string $status,
        public readonly Context $context,
    ) {
    }
}
