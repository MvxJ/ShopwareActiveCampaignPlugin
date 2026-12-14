<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Inbox;

/**
 * One row of activecampaign_webhook_event. Ids are hex.
 */
final readonly class WebhookEventRecord
{
    /**
     * @param array<mixed> $payload
     */
    public function __construct(
        public string $id,
        public string $connectionId,
        public string $type,
        public WebhookEventStatus $status,
        public array $payload,
    ) {
    }

    public function parsed(): WebhookPayload
    {
        return WebhookPayload::fromArray($this->payload);
    }
}
