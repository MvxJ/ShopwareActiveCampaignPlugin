<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Webhook\Extension;

use Mvx\ActiveCampaign\Webhook\Entity\RemoteContactDefinition;
use Shopware\Core\Checkout\Customer\CustomerDefinition;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\DataAbstractionLayer\EntityExtension;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * `customer.activeCampaignRemoteContacts`: the contact state reported by webhooks (one row per
 * connection), read only. The database foreign key removes the rows with the customer.
 */
final class CustomerRemoteContactExtension extends EntityExtension
{
    public const PROPERTY_NAME = 'activeCampaignRemoteContacts';

    public function extendFields(FieldCollection $collection): void
    {
        $collection->add((new OneToManyAssociationField(self::PROPERTY_NAME, RemoteContactDefinition::class, 'customer_id', 'id'))
            ->addFlags(new ApiAware(AdminApiSource::class)));
    }

    /**
     * Shopware 6.6 (removed from EntityExtension in 6.7).
     */
    public function getDefinitionClass(): string
    {
        return CustomerDefinition::class;
    }

    public function getEntityName(): string
    {
        return CustomerDefinition::ENTITY_NAME;
    }
}
