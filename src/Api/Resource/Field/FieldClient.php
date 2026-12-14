<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\Resource\Field;

use Mvx\ActiveCampaign\Api\Http\RestClient;
use Mvx\ActiveCampaign\Api\Query\ListQuery;
use Mvx\ActiveCampaign\Api\Query\Paginator;

/**
 * Custom contact fields (/fields), their options (/fieldOption/bulk) and list relations (/fieldRels).
 */
final readonly class FieldClient
{
    public function __construct(
        private RestClient $rest,
    ) {
    }

    /**
     * @return list<Field>
     */
    public function all(): array
    {
        $fields = [];
        foreach ((new Paginator($this->rest))->iterate('fields', 'fields', new ListQuery()) as $data) {
            $fields[] = Field::fromArray($data);
        }

        return $fields;
    }

    public function get(int $id): Field
    {
        return Field::fromArray($this->rest->get('fields/' . $id)->json()->requiredObject('field')->raw());
    }

    public function create(FieldDefinition $definition): Field
    {
        return Field::fromArray($this->rest->post('fields', $definition->toArray())->json()->requiredObject('field')->raw());
    }

    public function delete(int $id): void
    {
        $this->rest->delete('fields/' . $id);
    }

    /**
     * Adds options to a dropdown, multiselect, radio or checkbox field.
     *
     * @param array<string, string> $options value => label
     */
    public function addOptions(int $fieldId, array $options): void
    {
        $fieldOptions = [];
        foreach ($options as $value => $label) {
            $fieldOptions[] = ['field' => (string) $fieldId, 'label' => $label, 'value' => (string) $value];
        }

        $this->rest->post('fieldOption/bulk', ['fieldOptions' => $fieldOptions]);
    }

    /**
     * Makes the field available on a list (0 = all lists).
     */
    public function relateToList(int $fieldId, int $listId = 0): void
    {
        $this->rest->post('fieldRels', ['fieldRel' => ['field' => $fieldId, 'relid' => $listId]], idempotent: true);
    }
}
