<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Coupon\Issue;

/**
 * @phpstan-type IssueArray array{code: string, assignmentId: string, reused: bool, contactId: ?int, dryRun: bool}
 */
final readonly class IssueResult
{
    public function __construct(
        public string $code,
        public string $assignmentId,
        public bool $reused,
        public ?int $contactId,
        public bool $dryRun = false,
    ) {
    }

    /**
     * @return IssueArray
     */
    public function toArray(): array
    {
        return ['code' => $this->code, 'assignmentId' => $this->assignmentId, 'reused' => $this->reused, 'contactId' => $this->contactId, 'dryRun' => $this->dryRun];
    }
}
