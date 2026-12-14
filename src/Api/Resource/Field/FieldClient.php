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

    /**
     * Fields with their options and list relations, read from the sideloaded `fieldOptions` and
     * `fieldRels` of the field pages (`include=options,relations`).
     *
     * @todo sandbox: shape and pagination of the sideloads (assumed: the options and relations of
     *       the fields of the page, linked by `field`).
     *
     * @return list<Field>
     */
    public function allWithOptions(): array
    {
        $paginator = new Paginator($this->rest);
        $query = new ListQuery(include: ['options', 'relations']);
        $fields = [];
        do {
            $page = $paginator->page('fields', 'fields', $query);
            $options = [];
            foreach ($page->included['fieldOptions'] ?? [] as $option) {
                $fieldId = $option['field'] ?? null;
                if (is_numeric($fieldId) && \is_scalar($option['value'] ?? null)) {
                    $options[(int) $fieldId][] = FieldOption::fromArray($option);
                }
            }
            $relations = [];
            foreach ($page->included['fieldRels'] ?? [] as $relation) {
                if (is_numeric($relation['field'] ?? null) && is_numeric($relation['relid'] ?? null)) {
                    $relations[(int) $relation['field']][] = (int) $relation['relid'];
                }
            }
            foreach ($page->items as $data) {
                $field = Field::fromArray($data);
                $listIds = array_values(array_unique($relations[$field->id] ?? []));
                sort($listIds);
                $fields[] = $field->with($options[$field->id] ?? [], $listIds);
            }
            $query = $query->withOffset($query->offset + \count($page->items));
        } while ($page->hasMore());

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
