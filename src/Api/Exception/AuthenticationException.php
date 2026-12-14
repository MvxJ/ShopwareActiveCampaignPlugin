<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Exception;

/**
 * HTTP 401 or 403: the API token is invalid or the user lacks the permission.
 */
final class AuthenticationException extends PermanentApiException
{
}
