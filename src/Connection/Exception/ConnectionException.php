<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Exception;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Errors of the connection use cases. The administration maps every error code to the snippet
 * mvx-active-campaign.connection.error.<CODE>.
 */
final class ConnectionException extends HttpException
{
    public const INVALID_INPUT = 'MVX_ACTIVE_CAMPAIGN__INVALID_INPUT';
    public const INVALID_API_URL = 'MVX_ACTIVE_CAMPAIGN__INVALID_API_URL';
    public const INVALID_API_KEY = 'MVX_ACTIVE_CAMPAIGN__INVALID_API_KEY';
    public const ACCOUNT_UNREACHABLE = 'MVX_ACTIVE_CAMPAIGN__ACCOUNT_UNREACHABLE';
    public const CONNECTION_TEST_FAILED = 'MVX_ACTIVE_CAMPAIGN__CONNECTION_TEST_FAILED';
    public const API_KEY_REQUIRED = 'MVX_ACTIVE_CAMPAIGN__API_KEY_REQUIRED';
    public const CREDENTIALS_UNREADABLE = 'MVX_ACTIVE_CAMPAIGN__CREDENTIALS_UNREADABLE';
    public const SALES_CHANNEL_ALREADY_ASSIGNED = 'MVX_ACTIVE_CAMPAIGN__SALES_CHANNEL_ALREADY_ASSIGNED';
    public const NOT_FOUND = 'MVX_ACTIVE_CAMPAIGN__CONNECTION_NOT_FOUND';
    public const REMOTE_CLEANUP_FAILED = 'MVX_ACTIVE_CAMPAIGN__REMOTE_CLEANUP_FAILED';
    public const PERMISSION_DENIED = 'MVX_ACTIVE_CAMPAIGN__PERMISSION_DENIED';

    public static function invalidInput(string $field, string $reason): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::INVALID_INPUT, 'Invalid value for "{{ field }}": {{ reason }}', ['field' => $field, 'reason' => $reason]);
    }

    public static function invalidApiUrl(string $reason, ?\Throwable $previous = null): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::INVALID_API_URL, '{{ reason }}', ['reason' => $reason], $previous);
    }

    public static function invalidApiKey(string $reason): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::INVALID_API_KEY, 'ActiveCampaign rejected the API key: {{ reason }}', ['reason' => $reason]);
    }

    public static function accountUnreachable(string $reason): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::ACCOUNT_UNREACHABLE, 'ActiveCampaign could not be reached: {{ reason }}', ['reason' => $reason]);
    }

    public static function connectionTestFailed(string $reason): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::CONNECTION_TEST_FAILED, 'The connection test failed: {{ reason }}', ['reason' => $reason]);
    }

    public static function apiKeyRequired(): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::API_KEY_REQUIRED, 'An API key is required.');
    }

    public static function credentialsUnreadable(string $connectionId): self
    {
        return new self(
            Response::HTTP_BAD_REQUEST,
            self::CREDENTIALS_UNREADABLE,
            'The stored API key of connection {{ connectionId }} cannot be decrypted; enter it again.',
            ['connectionId' => $connectionId],
        );
    }

    /**
     * @param list<string> $salesChannelIds
     */
    public static function salesChannelAlreadyAssigned(array $salesChannelIds): self
    {
        return new self(
            Response::HTTP_BAD_REQUEST,
            self::SALES_CHANNEL_ALREADY_ASSIGNED,
            'These sales channels already belong to another ActiveCampaign connection: {{ salesChannelIds }}',
            ['salesChannelIds' => implode(', ', $salesChannelIds)],
        );
    }

    public static function notFound(string $connectionId): self
    {
        return new self(Response::HTTP_NOT_FOUND, self::NOT_FOUND, 'ActiveCampaign connection {{ connectionId }} not found.', ['connectionId' => $connectionId]);
    }

    /**
     * @param list<array{step: string, status: string, message: ?string}> $steps
     */
    public static function remoteCleanupFailed(array $steps): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::REMOTE_CLEANUP_FAILED,
            'The data in ActiveCampaign could not be removed; the connection was kept.',
            ['steps' => $steps],
        );
    }

    public static function permissionDenied(string $privilege): self
    {
        return new self(Response::HTTP_FORBIDDEN, self::PERMISSION_DENIED, 'Missing privilege {{ privilege }}.', ['privilege' => $privilege]);
    }
}
