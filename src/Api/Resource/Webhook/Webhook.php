<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Webhook;

use Mvx\ActiveCampaign\Api\Http\JsonObject;

final readonly class Webhook
{
    /**
     * @param list<string> $events
     * @param list<string> $sources
     * @param array<mixed> $raw
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $url,
        public array $events,
        public array $sources,
        public int $listId,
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
            $json->string('name'),
            $json->string('url'),
            $json->strings('events'),
            $json->strings('sources'),
            $json->nullableInt('listid') ?? 0,
            $data,
        );
    }
}
