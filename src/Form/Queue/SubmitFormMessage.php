<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Queue;

use Mvx\ActiveCampaign\Sync\Queue\AbstractOperationMessage;

/**
 * Sends one stored form submission to ActiveCampaign. Carries ids only; the values are read from
 * the submission row.
 */
final readonly class SubmitFormMessage extends AbstractOperationMessage
{
    public function __construct(
        string $connectionId,
        public string $submissionId,
        int $attempt = 0,
    ) {
        parent::__construct($connectionId, $attempt);
    }

    public function withAttempt(int $attempt): static
    {
        return new static($this->connectionId, $this->submissionId, $attempt);
    }
}
