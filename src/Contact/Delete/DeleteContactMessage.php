<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Delete;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * Deletes an ActiveCampaign contact whose last Shopware record was deleted. Carries the contact id
 * read before the delete cascade removed the sync state.
 */
final readonly class DeleteContactMessage extends AbstractOperationMessage
{
    public function __construct(
        string $connectionId,
        public string $contactId,
        int $attempt = 0,
    ) {
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->contactId, $attempt);
    }
}
