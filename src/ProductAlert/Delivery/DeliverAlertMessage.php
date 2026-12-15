<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\ProductAlert\Delivery;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * One alert for one person: the contact gets the SW_ALERT_* fields, then the event is tracked. The
 * alert row (if any) is already marked notified, so a person gets each alert once. Prices are in the
 * currency, gross as the storefront shows them.
 */
readonly class DeliverAlertMessage extends AbstractOperationMessage
{
    final public function __construct(
        string $connectionId,
        public string $type,
        public string $productId,
        public string $salesChannelId,
        public string $languageId,
        public string $currencyId,
        public string $email,
        public ?string $alertId,
        public ?float $price,
        public ?float $oldPrice,
        int $attempt = 0,
    ) {
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->type, $this->productId, $this->salesChannelId, $this->languageId, $this->currencyId, $this->email, $this->alertId, $this->price, $this->oldPrice, $attempt);
    }
}
