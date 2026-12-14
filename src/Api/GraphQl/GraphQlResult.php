<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\GraphQl;

use Mvx\ActiveCampaign\Api\Http\JsonObject;

final readonly class GraphQlResult
{
    /**
     * @param array<mixed> $data
     * @param array<mixed> $extensions
     */
    public function __construct(
        public array $data,
        public array $extensions = [],
    ) {
    }

    public function json(): JsonObject
    {
        return new JsonObject($this->data);
    }
}
