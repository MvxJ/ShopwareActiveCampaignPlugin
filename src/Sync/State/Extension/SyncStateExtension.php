<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Sync\State\Extension;

use Mvx\ActiveCampaign\Sync\State\Entity\SyncStateDefinition;
use Mvx\ActiveCampaign\Sync\State\SyncEntity;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\DataAbstractionLayer\EntityExtension;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Adds the association `activeCampaignSyncStates` (one row per connection and remote type) to a
 * synced core entity, readable through the Admin API.
 *
 * Orders and products are versioned: their association has no CascadeDelete flag, so that the
 * VersionManager does not copy sync state into draft versions (e.g. editing an order in the
 * administration). The database foreign key removes the rows when the live record is deleted.
 */
abstract class SyncStateExtension extends EntityExtension
{
    public const PROPERTY_NAME = 'activeCampaignSyncStates';

    abstract protected function syncEntity(): SyncEntity;

    public function extendFields(FieldCollection $collection): void
    {
        $entity = $this->syncEntity();
        $field = new OneToManyAssociationField(self::PROPERTY_NAME, SyncStateDefinition::class, $entity->fkColumn(), 'id');
        $field->addFlags(new ApiAware(AdminApiSource::class));

        if ($entity->versionColumn() === null) {
            $field->addFlags(new CascadeDelete());
        }

        $collection->add($field);
    }

    public function getEntityName(): string
    {
        return $this->syncEntity()->value;
    }
}
