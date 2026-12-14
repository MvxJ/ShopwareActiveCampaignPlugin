<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Deal;

use Mvx\ActiveCampaign\Api\Exception\RetryableApiException;

/**
 * The order's deal does not exist yet (its sync may still be queued): retried with backoff.
 */
final class DealPendingException extends RetryableApiException
{
    public static function forOrder(string $orderId): self
    {
        return new self('The deal of order ' . $orderId . ' does not exist yet.');
    }
}
