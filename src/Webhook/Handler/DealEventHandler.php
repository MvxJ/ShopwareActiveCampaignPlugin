<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Handler;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\Webhook\Inbox\WebhookPayload;

/**
 * deal_update (registered only with the CRM module): no state is changed; the queue handler
 * dispatches ActiveCampaignWebhookReceivedEvent for the CRM and Flow Builder modules.
 */
final readonly class DealEventHandler implements WebhookEventHandlerInterface
{
    public function types(): array
    {
        return ['deal_update'];
    }

    public function handle(WebhookPayload $payload, ConnectionEntity $connection): HandlerResult
    {
        return HandlerResult::processed();
    }
}
