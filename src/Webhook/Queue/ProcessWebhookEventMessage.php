<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Queue;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * Processes one stored webhook event (live lane). Carries only the inbox row id.
 */
final readonly class ProcessWebhookEventMessage extends AbstractOperationMessage
{
    public function __construct(
        string $connectionId,
        public string $eventId,
        int $attempt = 0,
    ) {
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->eventId, $attempt);
    }
}
