<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

final class ChannelConsentException extends HttpException
{
    public const NOT_AVAILABLE = 'MVX_ACTIVE_CAMPAIGN__CHANNEL_CONSENT_NOT_AVAILABLE';
    public const PHONE_INVALID = 'MVX_AC_PHONE_INVALID';
    public const INVALID_BODY = 'MVX_ACTIVE_CAMPAIGN__CHANNEL_CONSENT_INVALID_BODY';
    public const TOO_MANY_REQUESTS = 'MVX_ACTIVE_CAMPAIGN__CHANNEL_CONSENT_TOO_MANY_REQUESTS';

    public static function notAvailable(): self
    {
        return new self(Response::HTTP_NOT_FOUND, self::NOT_AVAILABLE, 'SMS and WhatsApp consents are not offered in this sales channel.');
    }

    public static function phoneInvalid(): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::PHONE_INVALID, 'The phone number is missing or cannot be converted to the international format.');
    }

    public static function invalidBody(string $message): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::INVALID_BODY, $message);
    }

    public static function tooManyRequests(int $seconds): self
    {
        return new self(Response::HTTP_TOO_MANY_REQUESTS, self::TOO_MANY_REQUESTS, 'Too many requests, try again in {{ seconds }} seconds.', ['seconds' => max(1, $seconds)]);
    }
}
