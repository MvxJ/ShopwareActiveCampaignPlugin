<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Http;

final readonly class ApiResponse
{
    /**
     * @param array<mixed> $data decoded JSON body ([] for an empty body)
     */
    public function __construct(
        public int $statusCode,
        public array $data,
        public ?int $rateLimitRemaining = null,
    ) {
    }

    public function json(): JsonObject
    {
        return new JsonObject($this->data);
    }
}
