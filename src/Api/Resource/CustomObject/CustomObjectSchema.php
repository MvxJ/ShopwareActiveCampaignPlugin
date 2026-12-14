<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\CustomObject;

use Mvx\ActiveCampaign\Api\Http\JsonObject;

final readonly class CustomObjectSchema
{
    /**
     * @param array<mixed> $raw
     */
    public function __construct(
        public string $id,
        public string $slug,
        public string $singularLabel,
        public string $pluralLabel,
        public array $raw = [],
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $json = new JsonObject($data);
        $labels = $json->object('labels');

        return new self($json->string('id'), $json->string('slug'), $labels->string('singular'), $labels->string('plural'), $data);
    }
}
