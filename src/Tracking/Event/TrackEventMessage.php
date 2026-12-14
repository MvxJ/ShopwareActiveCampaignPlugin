<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tracking\Event;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * One tracked event for ActiveCampaign event tracking. It carries the contact's e-mail (the
 * endpoint identifies contacts by e-mail only); the message lives in the queue for seconds and is
 * dropped after a day (ActiveCampaign would date a late event at its delivery).
 */
final readonly class TrackEventMessage extends AbstractOperationMessage
{
    public function __construct(
        string $connectionId,
        public string $event,
        public string $email,
        public ?string $eventData,
        public int $occurredAt,
        int $attempt = 0,
    ) {
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->event, $this->email, $this->eventData, $this->occurredAt, $attempt);
    }
}
