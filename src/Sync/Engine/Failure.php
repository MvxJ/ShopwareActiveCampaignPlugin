<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

/**
 * A classified error: outcome, error code stored in the sync state and the (unredacted) message.
 */
final readonly class Failure
{
    public function __construct(
        public FailureOutcome $outcome,
        public string $code,
        public string $message,
        public ?int $retryAfterSeconds = null,
        public ?\Throwable $exception = null,
    ) {
    }
}
