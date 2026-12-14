<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Exception;

/**
 * HTTP 422: ActiveCampaign rejected the payload, see getErrorTitles().
 */
final class ValidationException extends PermanentApiException
{
}
