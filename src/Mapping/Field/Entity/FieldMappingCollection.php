<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Field\Entity;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<FieldMappingEntity>
 */
final class FieldMappingCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return FieldMappingEntity::class;
    }
}
