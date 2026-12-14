<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Http;

use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\RateLimit\RateLimitBucket;

/**
 * Low-level REST access to /api/3 of one account. Prefer the typed resource clients.
 */
final readonly class RestClient
{
    public function __construct(
        private Transport $transport,
    ) {
    }

    /**
     * @param ListQuery|array<string, mixed> $query
     */
    public function get(string $path, ListQuery|array $query = []): ApiResponse
    {
        return $this->transport->send(new ApiRequest(
            HttpMethod::Get,
            $path,
            $query instanceof ListQuery ? $query->toQuery() : $query,
        ));
    }

    /**
     * @param array<string, mixed> $body
     * @param bool $idempotent true for upserts that may be repeated after a 5xx or a lost connection
     */
    public function post(string $path, array $body, bool $idempotent = false, RateLimitBucket $bucket = RateLimitBucket::Default): ApiResponse
    {
        return $this->transport->send(new ApiRequest(HttpMethod::Post, $path, [], $body, $idempotent, $bucket));
    }

    /**
     * @param array<string, mixed> $body
     */
    public function put(string $path, array $body): ApiResponse
    {
        return $this->transport->send(new ApiRequest(HttpMethod::Put, $path, [], $body));
    }

    public function delete(string $path): ApiResponse
    {
        return $this->transport->send(new ApiRequest(HttpMethod::Delete, $path));
    }

    public function transport(): Transport
    {
        return $this->transport;
    }
}
