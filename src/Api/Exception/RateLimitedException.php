<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Exception;

/**
 * HTTP 429 from ActiveCampaign, or the local rate limiter would have to wait too long.
 * The request was not processed; retry after retryAfterSeconds().
 */
final class RateLimitedException extends RetryableApiException
{
    /**
     * @param list<string> $errorTitles
     */
    public function __construct(
        string $message,
        private readonly int $retryAfter,
        ?int $statusCode = null,
        string $method = '',
        string $path = '',
        array $errorTitles = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $method, $path, $errorTitles, $previous);
    }

    public function retryAfterSeconds(): int
    {
        return $this->retryAfter;
    }
}
