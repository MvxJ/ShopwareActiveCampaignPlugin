<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Http;

use Mvx\ActiveCampaign\Api\RateLimit\RateLimitBucket;

final readonly class ApiRequest
{
    /**
     * @param string $path path below /api/3, e.g. "contacts/12"
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $body JSON body
     * @param bool $idempotent marks a POST as safe to repeat (upserts); GET, PUT and DELETE always are
     */
    public function __construct(
        public HttpMethod $method,
        public string $path,
        public array $query = [],
        public ?array $body = null,
        public bool $idempotent = false,
        public RateLimitBucket $bucket = RateLimitBucket::Default,
    ) {
    }

    public function isIdempotent(): bool
    {
        return $this->idempotent || $this->method->isIdempotent();
    }

    public function normalizedPath(): string
    {
        return '/' . ltrim($this->path, '/');
    }
}
