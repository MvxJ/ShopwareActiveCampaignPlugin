<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Exception;

/**
 * Base class of every error raised by the API layer. Callers decide on retries with
 * isRetryable(): retryable errors go back to the queue (with retryAfterSeconds() as delay when
 * set), permanent errors must not be retried with the same payload.
 */
abstract class ActiveCampaignApiException extends \RuntimeException
{
    /**
     * @param list<string> $errorTitles error titles returned by ActiveCampaign, already redacted
     */
    public function __construct(
        string $message,
        private readonly ?int $statusCode = null,
        private readonly string $method = '',
        private readonly string $path = '',
        private readonly array $errorTitles = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode ?? 0, $previous);
    }

    abstract public function isRetryable(): bool;

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    /**
     * Request path without query string.
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * @return list<string>
     */
    public function getErrorTitles(): array
    {
        return $this->errorTitles;
    }

    public function retryAfterSeconds(): ?int
    {
        return null;
    }
}
