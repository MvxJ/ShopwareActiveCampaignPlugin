<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\CustomObject\Payload;

use Mvx\ActiveCampaign\Config\Module;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionEntity;
use Mvx\ActiveCampaign\CustomObject\Schema\SchemaStateStore;
use Mvx\ActiveCampaign\CustomObject\Settings\CustomObjectSettingsProvider;
use Mvx\ActiveCampaign\CustomObject\Type\CustomObjectTypeRegistry;
use Mvx\ActiveCampaign\Ecom\RowValue;
use Mvx\ActiveCampaign\Sync\Payload\PayloadBuilderInterface;
use Mvx\ActiveCampaign\Sync\Payload\PayloadDraft;
use Mvx\ActiveCampaign\Sync\Payload\SkipReason;
use Mvx\ActiveCampaign\Sync\State\RemoteType;
use Shopware\Core\Framework\Context;

/**
 * Custom object record of a Shopware record. Payload: `{schemaId, externalId, customerId, email,
 * fields: [{id, value}]}` (externalId = Shopware id; the schema id is part of the payload, so a
 * re-created schema gets every record again; empty values are left out).
 *
 * Skipped: the type is off for the connection (custom_object_disabled), its schema is not ready yet
 * (custom_object_schema_missing; the provisioner re-indexes once it is), the record has no customer
 * (no_customer) or the customer no e-mail address. Erased people are skipped by ErasureGuard.
 */
abstract readonly class AbstractCustomObjectPayloadBuilder implements PayloadBuilderInterface
{
    public const SKIP_DISABLED = 'custom_object_disabled';
    public const SKIP_SCHEMA_MISSING = 'custom_object_schema_missing';

    public function __construct(
        private CustomObjectSettingsProvider $settings,
        private SchemaStateStore $schemas,
        private CustomObjectTypeRegistry $types,
    ) {
    }

    public function remoteType(): RemoteType
    {
        return RemoteType::CustomObjectRecord;
    }

    public function module(): Module
    {
        return Module::CustomObjects;
    }

    public function build(array $entityIds, ConnectionEntity $connection, Context $context): array
    {
        if ($entityIds === []) {
            return [];
        }
        $type = $this->types->forEntity($this->entity());
        if ($type === null) {
            return array_fill_keys($entityIds, new SkipReason(SkipReason::NO_BUILDER));
        }
        $rows = $this->rows($entityIds);
        $enabled = $this->settings->forConnection($connection->getId())->isEnabled($type->key());
        $schema = $this->schemas->find($connection->getId(), $type->key());

        $result = [];
        $eligible = [];
        foreach ($rows as $id => $row) {
            $result[$id] = match (true) {
                !$enabled => new SkipReason(self::SKIP_DISABLED),
                RowValue::nullableString($row['customer_id'] ?? null) === null => new SkipReason(SkipReason::NO_CUSTOMER),
                RowValue::nullableString($row['email'] ?? null) === null => new SkipReason(SkipReason::NO_EMAIL),
                $schema === null || !$schema->isReady() => new SkipReason(self::SKIP_SCHEMA_MISSING),
                default => null,
            };
            if ($result[$id] === null) {
                $eligible[$id] = $row;
            }
        }
        $values = $this->fields($eligible);

        foreach ($eligible as $id => $row) {
            $fields = [];
            foreach ($values[$id] ?? [] as $fieldId => $value) {
                if ($value !== null && $value !== '') {
                    $fields[] = ['id' => $fieldId, 'value' => $value];
                }
            }
            $result[$id] = new PayloadDraft(RowValue::string($row['channel']), [
                'schemaId' => $schema?->schemaId,
                'externalId' => (string) $id,
                'customerId' => RowValue::string($row['customer_id']),
                'email' => RowValue::string($row['email']),
                'fields' => $fields,
            ]);
        }

        return array_filter($result, static fn (mixed $value): bool => $value !== null);
    }

    /**
     * Rows of the records keyed by hex id with at least `channel`, `customer_id` and `email`
     * (lower case); missing records are absent. One query per batch.
     *
     * @param list<string> $entityIds
     *
     * @return array<string, array<string, mixed>>
     */
    abstract protected function rows(array $entityIds): array;

    /**
     * Field values (field id => scalar or null) of the eligible rows, keyed by entity id.
     *
     * @param array<string, array<string, mixed>> $rows
     *
     * @return array<string, array<string, scalar|null>>
     */
    abstract protected function fields(array $rows): array;

    /**
     * ISO 8601 with offset (ActiveCampaign datetime fields) of a UTC database timestamp.
     */
    public static function isoDate(mixed $value): ?string
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }

        return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format(\DATE_ATOM);
    }
}
