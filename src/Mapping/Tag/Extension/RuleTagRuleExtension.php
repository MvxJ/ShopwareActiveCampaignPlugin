<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Tag\Extension;

use Mvx\ActiveCampaign\Mapping\Tag\Entity\TagRuleDefinition;
use Shopware\Core\Content\Rule\RuleDefinition;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\DataAbstractionLayer\EntityExtension;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * `rule.activeCampaignTagRules`: lets the administration list the tag rules of a rule (assignment
 * tab of the rule) and filter rules by their conditions (rule awareness). Deleting a rule deletes
 * its tag rules.
 */
final class RuleTagRuleExtension extends EntityExtension
{
    public const PROPERTY_NAME = 'activeCampaignTagRules';

    public function extendFields(FieldCollection $collection): void
    {
        $collection->add(
            (new OneToManyAssociationField(self::PROPERTY_NAME, TagRuleDefinition::class, 'rule_id', 'id'))
                ->addFlags(new ApiAware(AdminApiSource::class), new CascadeDelete()),
        );
    }

    /**
     * Shopware 6.6 (removed from EntityExtension in 6.7).
     */
    public function getDefinitionClass(): string
    {
        return RuleDefinition::class;
    }

    public function getEntityName(): string
    {
        return RuleDefinition::ENTITY_NAME;
    }
}
