<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Exception;

/**
 * A successful response whose body is not the expected JSON.
 */
final class InvalidResponseException extends PermanentApiException
{
}
