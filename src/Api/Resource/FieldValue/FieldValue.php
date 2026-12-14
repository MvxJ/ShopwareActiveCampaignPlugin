<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\FieldValue;

use Mvx\ActiveCampaign\Api\Http\JsonObject;

final readonly class FieldValue
{
    /**
     * @param array<mixed> $raw
     */
    public function __construct(
        public int $id,
        public int $contactId,
        public int $fieldId,
        public string $value,
        public array $raw = [],
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $json = new JsonObject($data);

        return new self($json->int('id'), $json->int('contact'), $json->int('field'), $json->string('value'), $data);
    }
}
