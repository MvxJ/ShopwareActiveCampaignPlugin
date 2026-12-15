<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Preference;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

final class PreferenceException extends HttpException
{
    public const NOT_AVAILABLE = 'MVX_ACTIVE_CAMPAIGN__PREFERENCES_NOT_AVAILABLE';
    public const UNKNOWN_LIST = 'MVX_ACTIVE_CAMPAIGN__PREFERENCES_UNKNOWN_LIST';
    public const INVALID_BODY = 'MVX_ACTIVE_CAMPAIGN__PREFERENCES_INVALID_BODY';
    public const TOO_MANY_REQUESTS = 'MVX_ACTIVE_CAMPAIGN__PREFERENCES_TOO_MANY_REQUESTS';

    public static function notAvailable(): self
    {
        return new self(Response::HTTP_NOT_FOUND, self::NOT_AVAILABLE, 'No list can be managed in this sales channel.');
    }

    public static function unknownList(string $listId): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::UNKNOWN_LIST, 'The list {{ listId }} can not be managed.', ['listId' => $listId]);
    }

    public static function invalidBody(string $message): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::INVALID_BODY, $message);
    }

    /**
     * "seconds" is the parameter Shopware 6.7 turns into the Retry-After header.
     */
    public static function tooManyRequests(int $seconds): self
    {
        return new self(Response::HTTP_TOO_MANY_REQUESTS, self::TOO_MANY_REQUESTS, 'Too many requests, try again in {{ seconds }} seconds.', ['seconds' => max(1, $seconds)]);
    }
}
