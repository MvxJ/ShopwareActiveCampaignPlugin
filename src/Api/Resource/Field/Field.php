<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Field;

use Mvx\ActiveCampaign\Api\Http\JsonObject;

/**
 * A custom contact field.
 */
final readonly class Field
{
    /**
     * @param array<mixed>      $raw
     * @param list<FieldOption> $options   only filled by FieldClient::allWithOptions()
     * @param list<int>         $listIds   lists the field is related to (0 = all lists), same
     */
    public function __construct(
        public int $id,
        public string $title,
        public ?FieldType $type,
        public string $personalizationTag,
        public array $raw = [],
        public array $options = [],
        public array $listIds = [],
    ) {
    }

    /**
     * @param list<FieldOption> $options
     * @param list<int>         $listIds
     */
    public function with(array $options, array $listIds): self
    {
        return new self($this->id, $this->title, $this->type, $this->personalizationTag, $this->raw, $options, $listIds);
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $json = new JsonObject($data);

        return new self($json->int('id'), $json->string('title'), FieldType::tryFrom($json->string('type')), $json->string('perstag'), $data);
    }
}
