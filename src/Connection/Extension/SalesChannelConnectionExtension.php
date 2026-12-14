<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Extension;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Connection\Entity\ConnectionSalesChannelDefinition;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\DataAbstractionLayer\EntityExtension;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\System\SalesChannel\SalesChannelDefinition;

/**
 * Reverse side of ConnectionDefinition.salesChannels (at most one connection per sales channel).
 * The assignment rows are removed by the database foreign key when a sales channel is deleted.
 */
final class SalesChannelConnectionExtension extends EntityExtension
{
    public const PROPERTY_NAME = 'activeCampaignConnections';

    public function extendFields(FieldCollection $collection): void
    {
        $collection->add((new ManyToManyAssociationField(
            self::PROPERTY_NAME,
            ConnectionDefinition::class,
            ConnectionSalesChannelDefinition::class,
            'sales_channel_id',
            'connection_id',
        ))->addFlags(new ApiAware(AdminApiSource::class)));
    }

    public function getEntityName(): string
    {
        return SalesChannelDefinition::ENTITY_NAME;
    }

    /**
     * Shopware 6.6 (removed from EntityExtension in 6.7).
     */
    public function getDefinitionClass(): string
    {
        return SalesChannelDefinition::class;
    }
}
