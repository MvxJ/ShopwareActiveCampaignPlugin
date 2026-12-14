<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Entity;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Mapping\Field\MappingDirection;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Field;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Maps one Shopware value to one ActiveCampaign field of a connection. target_field is a standard
 * key (`firstName`) or `field:<ActiveCampaign field id>`; one target field has exactly one source.
 * target_field_type is the ActiveCampaign field type (values are formatted by it). transformations
 * is an ordered list of {type, options}, see Transform\TransformationType.
 */
final class FieldMappingDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'activecampaign_field_mapping';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return FieldMappingEntity::class;
    }

    public function getCollectionClass(): string
    {
        return FieldMappingCollection::class;
    }

    /**
     * @return array<string, mixed>
     */
    public function getDefaults(): array
    {
        return ['direction' => MappingDirection::Out->value, 'active' => true, 'position' => 0, 'isDefault' => false];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection(array_map(self::api(...), [
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('connection_id', 'connectionId', ConnectionDefinition::class))->addFlags(new Required()),
            (new StringField('target_object', 'targetObject', 32))->addFlags(new Required()),
            (new StringField('target_field', 'targetField'))->addFlags(new Required()),
            new StringField('target_field_label', 'targetFieldLabel'),
            new StringField('target_field_type', 'targetFieldType', 16),
            (new StringField('source_type', 'sourceType', 32))->addFlags(new Required()),
            new StringField('source_path', 'sourcePath'),
            new JsonField('transformations', 'transformations'),
            (new StringField('direction', 'direction', 8))->addFlags(new Required()),
            new BoolField('active', 'active'),
            new IntField('position', 'position'),
            new BoolField('is_default', 'isDefault'),
            new ManyToOneAssociationField('connection', 'connection_id', ConnectionDefinition::class, 'id', false),
        ]));
    }

    private static function api(Field $field): Field
    {
        return $field->addFlags(new ApiAware(AdminApiSource::class));
    }
}
