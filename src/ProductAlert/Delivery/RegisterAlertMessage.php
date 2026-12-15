<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Delivery;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * An alert became active: the contact is created (or found), subscribed to the notification list
 * and tagged, so the later event finds an existing contact.
 */
final readonly class RegisterAlertMessage extends AbstractOperationMessage
{
    public function __construct(
        string $connectionId,
        public string $alertId,
        int $attempt = 0,
    ) {
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->alertId, $attempt);
    }
}
