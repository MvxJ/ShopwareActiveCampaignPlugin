<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Ecom;

use Mvx\ActiveCampaign\Api\Http\JsonObject;

/**
 * A DeepData integration connection (/connections). Its id is the "legacyConnectionId" of the
 * Ecom GraphQL API.
 */
final readonly class EcomConnection
{
    /**
     * @param array<mixed> $raw
     */
    public function __construct(
        public int $id,
        public string $service,
        public string $externalId,
        public string $name,
        public int $status,
        public int $syncStatus,
        public array $raw = [],
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $json = new JsonObject($data);

        return new self(
            $json->int('id'),
            $json->string('service'),
            $json->string('externalid'),
            $json->string('name'),
            $json->nullableInt('status') ?? 0,
            $json->nullableInt('syncStatus') ?? 0,
            $data,
        );
    }
}
