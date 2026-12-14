<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Log\Entity;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Field;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\WriteProtected;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Read model of activecampaign_log for the administration (event log grid). Only the plugin writes
 * log rows (Log\DatabaseLogHandler, plain SQL); every field is write protected.
 */
final class LogDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'activecampaign_log';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection(array_map(self::protect(...), [
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            new FkField('connection_id', 'connectionId', ConnectionDefinition::class),
            (new StringField('level', 'level', 16))->addFlags(new Required()),
            (new StringField('category', 'category', 16))->addFlags(new Required()),
            new StringField('code', 'code', 64),
            (new StringField('message', 'message', 1024))->addFlags(new Required()),
            new JsonField('context', 'context'),
            new StringField('entity_name', 'entityName', 64),
            new IdField('entity_id', 'entityId'),
            new ManyToOneAssociationField('connection', 'connection_id', ConnectionDefinition::class, 'id', false),
        ]));
    }

    private static function protect(Field $field): Field
    {
        return $field->addFlags(new ApiAware(AdminApiSource::class), new WriteProtected(Context::SYSTEM_SCOPE));
    }
}
