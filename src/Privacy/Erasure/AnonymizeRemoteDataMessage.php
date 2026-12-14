<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Erasure;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * Anonymises an erased person in ActiveCampaign (delete mode "anonymize"): the contact and/or the
 * e-commerce customer get the placeholder address derived from the seed. Carries the remote ids read
 * before the local data was removed.
 */
final readonly class AnonymizeRemoteDataMessage extends AbstractOperationMessage
{
    /**
     * @param list<string> $listIds lists of the contact, set to unsubscribed
     */
    public function __construct(
        string $connectionId,
        public string $seed,
        public ?string $contactId,
        public array $listIds = [],
        public ?string $noteId = null,
        public ?string $ecomCustomerId = null,
        int $attempt = 0,
    ) {
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->seed, $this->contactId, $this->listIds, $this->noteId, $this->ecomCustomerId, $attempt);
    }
}
