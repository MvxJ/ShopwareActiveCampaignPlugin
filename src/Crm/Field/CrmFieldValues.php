<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Crm\Field;

use Mvx\ActiveCampaign\Contact\Source\ContactRecordLoader;
use Mvx\ActiveCampaign\Mapping\Field\FieldMappingProvider;
use Mvx\ActiveCampaign\Mapping\Field\FieldMappingRecord;
use Mvx\ActiveCampaign\Mapping\Field\FieldValueResolver;
use Mvx\ActiveCampaign\Mapping\Field\MappingDirection;
use Mvx\ActiveCampaign\Mapping\Field\Source\ContactSourceLoader;
use Mvx\ActiveCampaign\Mapping\Field\TargetObject;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;

/**
 * Custom field values of the connection's account or deal field mappings (direction out, target
 * `field:<id>`), batched: the customer sources come from the contact source loader, the `order.*`
 * sources of deals from the caller. The values are part of the payload, so a mapping change
 * changes the hash.
 */
final readonly class CrmFieldValues
{
    public function __construct(
        private FieldMappingProvider $mappings,
        private ContactRecordLoader $records,
        private ContactSourceLoader $sources,
    ) {
    }

    /**
     * @param array<string, ?string>              $customerIds  customer id (hex) keyed by record id
     * @param array<string, array<string, mixed>> $extraSources further source values keyed by record id
     *
     * @return array<string, array<int, string>> field id => value, sorted, keyed by record id
     */
    public function values(TargetObject $target, string $connectionId, array $customerIds, array $extraSources = []): array
    {
        $mappings = $this->mappings($target, $connectionId);
        if ($mappings === [] || $customerIds === []) {
            return [];
        }

        $paths = array_values(array_filter(FieldValueResolver::paths(array_values($mappings)), static fn (string $path): bool => !str_starts_with($path, 'order.')));
        $customerSources = [];
        $ids = array_values(array_unique(array_filter($customerIds, static fn (?string $id): bool => $id !== null && $id !== '')));
        if ($paths !== [] && $ids !== []) {
            $customerSources = $this->sources->load($this->records->load(SyncEntity::Customer, $ids), $connectionId, $paths);
        }

        $values = [];
        foreach ($customerIds as $recordId => $customerId) {
            $sources = ($customerId !== null ? ($customerSources[$customerId] ?? []) : []) + ($extraSources[$recordId] ?? []);
            foreach ($mappings as $fieldId => $mapping) {
                $value = FieldValueResolver::resolve($mapping, $sources);
                if ($value !== null) {
                    $values[$recordId][$fieldId] = $value;
                }
            }
            if (isset($values[$recordId])) {
                ksort($values[$recordId]);
            }
        }

        return $values;
    }

    /**
     * @return array<int, FieldMappingRecord> keyed by ActiveCampaign field id
     */
    private function mappings(TargetObject $target, string $connectionId): array
    {
        $mappings = [];
        foreach ($this->mappings->forConnection($connectionId, $target, MappingDirection::Out) as $mapping) {
            $fieldId = $mapping->remoteFieldId();
            if ($fieldId !== null) {
                $mappings[$fieldId] = $mapping;
            }
        }

        return $mappings;
    }
}
