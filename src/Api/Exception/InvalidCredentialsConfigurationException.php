<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Exception;

/**
 * The connection settings are invalid (thrown before any HTTP request).
 */
final class InvalidCredentialsConfigurationException extends PermanentApiException
{
}
