<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Event;

use Mvx\ActiveCampaign\Webhook\Inbox\WebhookEventStatus;
use Shopware\Core\Framework\Context;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched in the queue worker after a webhook event was handled (after its writes), also for
 * events that change no state (deal_update). Extension point for Flow Builder triggers and the CRM
 * module. $data is the delivered form data; it contains personal data.
 */
final class ActiveCampaignWebhookReceivedEvent extends Event
{
    /**
     * @param array<mixed> $data
     */
    public function __construct(
        public readonly string $connectionId,
        public readonly string $type,
        public readonly array $data,
        public readonly WebhookEventStatus $status,
        public readonly Context $context,
    ) {
    }
}
