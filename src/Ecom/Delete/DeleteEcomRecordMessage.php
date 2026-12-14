<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Ecom\Delete;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * Deletes an e-commerce order (also an abandoned cart) or customer in ActiveCampaign. Carries the
 * remote id read before the delete cascade removed the sync state.
 */
final readonly class DeleteEcomRecordMessage extends AbstractOperationMessage
{
    public const ORDER = 'order';

    public const CUSTOMER = 'customer';

    public function __construct(
        string $connectionId,
        public string $type,
        public string $remoteId,
        int $attempt = 0,
    ) {
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->type, $this->remoteId, $attempt);
    }
}
