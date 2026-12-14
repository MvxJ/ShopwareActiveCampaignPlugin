<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Submission;

/**
 * Data of a submission to store. The payload is a copy of the values and of the form's list, tags
 * and automation at submit time, so later edits of the element do not change the given consent.
 */
final readonly class NewSubmission
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public string $connectionId,
        public string $salesChannelId,
        public ?string $cmsSlotId,
        public ?string $languageId,
        public SubmissionSource $source,
        public string $email,
        public array $payload,
        public bool $consentGiven,
        public ?string $consentText,
        public SubmissionStatus $status,
        public ?string $confirmHash,
        public ?string $ipHash,
    ) {
    }
}
