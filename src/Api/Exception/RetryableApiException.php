<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Exception;

/**
 * A temporary error: the same request may succeed later.
 */
abstract class RetryableApiException extends ActiveCampaignApiException
{
    public function isRetryable(): bool
    {
        return true;
    }
}
