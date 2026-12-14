<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Exception;

/**
 * An error that repeats when the same request is sent again.
 */
abstract class PermanentApiException extends ActiveCampaignApiException
{
    public function isRetryable(): bool
    {
        return false;
    }
}
