<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Tag\Entity;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<TagRuleEntity>
 */
final class TagRuleCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return TagRuleEntity::class;
    }
}
