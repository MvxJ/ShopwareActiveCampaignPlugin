<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Defaults;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Mapping\Field\Entity\FieldMappingDefinition;
use Mvx\ActiveCampaign\Mapping\Field\MappingDirection;
use Mvx\ActiveCampaign\Mapping\Field\Remote\FieldMetadataRefresher;
use Mvx\ActiveCampaign\Mapping\Field\Remote\FieldRequest;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteFieldCreator;
use Mvx\ActiveCampaign\Mapping\Field\TargetObject;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Creates the default field mappings of a connection. Idempotent: ActiveCampaign fields are reused
 * by personalization tag (so a second connection of the same account creates none), and a default
 * whose source or target is already mapped is skipped; mappings of the merchant are never changed.
 */
final readonly class DefaultFieldMappingCreator
{
    /**
     * @param EntityRepository<\Shopware\Core\Framework\DataAbstractionLayer\EntityCollection<\Shopware\Core\Framework\DataAbstractionLayer\Entity>> $repository
     */
    public function __construct(
        private Connection $connection,
        private RemoteFieldCreator $creator,
        private FieldMetadataRefresher $refresher,
        #[Autowire(service: 'activecampaign_field_mapping.repository')]
        private EntityRepository $repository,
    ) {
    }

    /**
     * @return int number of mappings created
     */
    public function create(string $connectionId): int
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT `target_field`, `source_path`, `is_default` FROM `' . FieldMappingDefinition::ENTITY_NAME . '`
             WHERE `connection_id` = ? AND `target_object` = ?',
            [Uuid::fromHexToBytes($connectionId), TargetObject::Contact->value],
        );
        $targets = array_flip(array_map(static fn (array $row): string => \is_string($row['target_field']) ? $row['target_field'] : '', $rows));
        $defaultSources = [];
        foreach ($rows as $row) {
            if ((bool) $row['is_default'] && \is_string($row['source_path'])) {
                $defaultSources[$row['source_path']] = true;
            }
        }

        $missing = array_filter(DefaultFieldMapping::all(), static fn (DefaultFieldMapping $default): bool => !isset($defaultSources[$default->sourcePath]));
        if ($missing === []) {
            return 0;
        }

        $this->refresher->refreshConnection($connectionId);
        $mappings = [];
        $position = 100;
        foreach ($missing as $default) {
            $field = $this->creator->create($connectionId, new FieldRequest($default->title, $default->type, $default->perstag), false)['field'];
            $target = 'field:' . $field->id;
            ++$position;
            if (isset($targets[$target])) {
                continue;
            }
            $targets[$target] = true;
            $mappings[] = [
                'connectionId' => $connectionId,
                'targetObject' => TargetObject::Contact->value,
                'targetField' => $target,
                'targetFieldLabel' => $field->title,
                'targetFieldType' => ($field->type ?? $default->type)->value,
                'sourceType' => $default->sourceType->value,
                'sourcePath' => $default->sourcePath,
                'direction' => MappingDirection::Out->value,
                'position' => $position,
                'isDefault' => true,
            ];
        }

        if ($mappings !== []) {
            $this->repository->create($mappings, Context::createCLIContext());
        }

        return \count($mappings);
    }
}
