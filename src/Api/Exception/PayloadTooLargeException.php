<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Exception;

/**
 * HTTP 413: the request body is too large.
 */
final class PayloadTooLargeException extends PermanentApiException
{
}
