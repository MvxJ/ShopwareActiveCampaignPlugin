<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Exception;

/**
 * HTTP 402: the ActiveCampaign account is not paid; affects the whole connection.
 */
final class PaymentRequiredException extends PermanentApiException
{
}
