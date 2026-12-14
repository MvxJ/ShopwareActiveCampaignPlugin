<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Exception;

/**
 * The request did not get an HTTP response (DNS error, timeout, connection reset).
 */
final class TransportException extends RetryableApiException
{
}
