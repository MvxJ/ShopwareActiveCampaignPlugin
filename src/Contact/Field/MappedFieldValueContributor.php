<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\Field;

use Mvx\ActiveCampaign\Mapping\Field\FieldMappingProvider;
use Mvx\ActiveCampaign\Mapping\Field\FieldMappingRecord;
use Mvx\ActiveCampaign\Mapping\Field\FieldValueResolver;
use Mvx\ActiveCampaign\Mapping\Field\MappingDirection;
use Mvx\ActiveCampaign\Mapping\Field\Source\ContactSourceLoader;
use Mvx\ActiveCampaign\Mapping\Field\TargetObject;
use Shopware\Core\Framework\Context;

/**
 * Custom field values of the connection's active contact field mappings (direction out or both,
 * target `field:<id>`). Loads only the sections the mappings read. Standard targets (firstName,
 * lastName, phone) stay with the contact builder.
 */
final readonly class MappedFieldValueContributor implements ContactFieldContributorInterface
{
    public function __construct(
        private FieldMappingProvider $mappings,
        private ContactSourceLoader $sources,
    ) {
    }

    public function contribute(array $records, string $connectionId, Context $context): array
    {
        $mappings = $this->mappings($connectionId);
        if ($mappings === [] || $records === []) {
            return [];
        }

        $values = [];
        foreach ($this->sources->load($records, $connectionId, FieldValueResolver::paths(array_values($mappings))) as $entityId => $sources) {
            foreach ($mappings as $fieldId => $mapping) {
                $value = FieldValueResolver::resolve($mapping, $sources);
                if ($value !== null) {
                    $values[$entityId][$fieldId] = $value;
                }
            }
        }

        return $values;
    }

    /**
     * @return array<int, FieldMappingRecord> keyed by ActiveCampaign field id
     */
    public function mappings(string $connectionId): array
    {
        $mappings = [];
        foreach ($this->mappings->forConnection($connectionId, TargetObject::Contact, MappingDirection::Out) as $mapping) {
            $fieldId = $mapping->remoteFieldId();
            if ($fieldId !== null) {
                $mappings[$fieldId] = $mapping;
            }
        }

        return $mappings;
    }
}
