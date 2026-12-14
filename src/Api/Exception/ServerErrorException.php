<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Exception;

/**
 * HTTP 5xx or 408 from ActiveCampaign.
 */
final class ServerErrorException extends RetryableApiException
{
}
