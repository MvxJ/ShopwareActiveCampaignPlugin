<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Trigger\Event;

/**
 * ActiveCampaign webhook deal_update (registered with the CRM module). Fires on every deal change;
 * flows narrow it with conditions on stageId. previousStageId only when the delivery carries it
 * (@todo sandbox the deal_update payload keys).
 */
final class DealUpdatedEvent extends AbstractWebhookFlowEvent
{
    public const EVENT_NAME = 'mvx_active_campaign.deal.updated';

    public static function scalarNames(): array
    {
        return ['dealId', 'dealTitle', 'stageId', 'previousStageId', 'pipelineId', 'status', 'source', 'orderId'];
    }

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
