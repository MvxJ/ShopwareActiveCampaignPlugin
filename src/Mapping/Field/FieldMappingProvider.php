<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Mapping\Field\Entity\FieldMappingDefinition;
use Mvx\ActiveCampaign\Mapping\Validation\Transformations;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Active field mappings of a connection, ordered by position. Loaded once per connection and
 * request / message; written or deleted mappings clear the memory.
 */
final class FieldMappingProvider implements EventSubscriberInterface, ResetInterface
{
    /** @var array<string, list<FieldMappingRecord>> */
    private array $byConnection = [];

    public function __construct(private readonly Connection $connection)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            FieldMappingDefinition::ENTITY_NAME . '.written' => 'reset',
            FieldMappingDefinition::ENTITY_NAME . '.deleted' => 'reset',
        ];
    }

    /**
     * @return list<FieldMappingRecord>
     */
    public function forConnection(string $connectionId, TargetObject $targetObject, MappingDirection $direction): array
    {
        return array_values(array_filter(
            $this->load($connectionId),
            static fn (FieldMappingRecord $mapping): bool => $mapping->targetObject === $targetObject
                && $mapping->direction->includes($direction),
        ));
    }

    public function reset(): void
    {
        $this->byConnection = [];
    }

    /**
     * @return list<FieldMappingRecord>
     */
    private function load(string $connectionId): array
    {
        if (isset($this->byConnection[$connectionId])) {
            return $this->byConnection[$connectionId];
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, `target_object`, `target_field`, `target_field_type`, `source_type`, `source_path`,
                    `transformations`, `direction`, `position`
             FROM `' . FieldMappingDefinition::ENTITY_NAME . '`
             WHERE `connection_id` = :connectionId AND `active` = 1
             ORDER BY `position`, `target_field`',
            ['connectionId' => Uuid::fromHexToBytes($connectionId)],
        );

        $mappings = [];
        foreach ($rows as $row) {
            $targetObject = TargetObject::tryFrom(self::string($row['target_object']));
            $sourceType = SourceType::tryFrom(self::string($row['source_type']));
            $direction = MappingDirection::tryFrom(self::string($row['direction']));
            if ($targetObject === null || $sourceType === null || $direction === null) {
                continue;
            }

            $mappings[] = new FieldMappingRecord(
                self::string($row['id']),
                $targetObject,
                self::string($row['target_field']),
                $sourceType,
                \is_string($row['source_path']) ? $row['source_path'] : null,
                Transformations::decode($row['transformations']),
                $direction,
                is_numeric($row['position']) ? (int) $row['position'] : 0,
                FieldType::tryFrom(self::string($row['target_field_type'])),
            );
        }

        return $this->byConnection[$connectionId] = $mappings;
    }

    private static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
