<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\MailingList\Entity;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ListMappingEntity>
 */
final class ListMappingCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ListMappingEntity::class;
    }
}
