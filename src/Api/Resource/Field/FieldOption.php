<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Field;

use Mvx\ActiveCampaign\Api\Http\JsonObject;

/**
 * An option of a dropdown, multiselect, radio or checkbox field. ActiveCampaign stores the value
 * in field values; the label is shown to users.
 */
final readonly class FieldOption
{
    public function __construct(
        public string $value,
        public string $label,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $json = new JsonObject($data);
        $value = $json->string('value');

        return new self($value, $json->string('label', $value));
    }
}
