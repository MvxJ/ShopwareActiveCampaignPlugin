<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\FieldValue;

use Mvx\ActiveCampaign\Api\Http\RestClient;

final readonly class FieldValueClient
{
    public function __construct(
        private RestClient $rest,
    ) {
    }

    /**
     * Sets the value of a custom field; ActiveCampaign updates an existing value for the same
     * contact and field.
     */
    public function set(int $contactId, int $fieldId, string $value): FieldValue
    {
        return FieldValue::fromArray($this->rest->post('fieldValues', [
            'fieldValue' => ['contact' => $contactId, 'field' => $fieldId, 'value' => $value],
            'useDefaults' => false,
        ], idempotent: true)->json()->requiredObject('fieldValue')->raw());
    }

    public function update(int $id, int $contactId, int $fieldId, string $value): FieldValue
    {
        return FieldValue::fromArray($this->rest->put('fieldValues/' . $id, [
            'fieldValue' => ['contact' => $contactId, 'field' => $fieldId, 'value' => $value],
        ])->json()->requiredObject('fieldValue')->raw());
    }

    public function delete(int $id): void
    {
        $this->rest->delete('fieldValues/' . $id);
    }

    /**
     * @return list<FieldValue>
     */
    public function ofContact(int $contactId): array
    {
        return array_map(
            static fn ($data): FieldValue => FieldValue::fromArray($data->raw()),
            $this->rest->get('contacts/' . $contactId . '/fieldValues')->json()->objects('fieldValues'),
        );
    }
}
