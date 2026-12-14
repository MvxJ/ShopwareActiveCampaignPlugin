<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\Engine;

/**
 * Thrown by a writer that found out while sending that the record must not be sent (e.g. the plan
 * lacks the feature). The engine records the record as skipped with the code instead of failed.
 */
final class SkipRecordException extends \RuntimeException
{
    public function __construct(
        public readonly string $reasonCode,
        string $message = '',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message === '' ? $reasonCode : $message, 0, $previous);
    }
}
