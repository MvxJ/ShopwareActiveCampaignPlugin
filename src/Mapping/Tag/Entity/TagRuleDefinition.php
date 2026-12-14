<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\Tag\Entity;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Mapping\Tag\TagAction;
use Shopware\Core\Content\Rule\RuleDefinition;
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
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * "When the Rule Builder rule matches, add (or remove) this tag." The rule is extended with the
 * reverse association (RuleTagRuleExtension) for the rule assignments in the administration; the
 * database foreign key cascades on delete as well. The tag name is stored without the
 * connection's prefix.
 */
final class TagRuleDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'activecampaign_tag_rule';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return TagRuleEntity::class;
    }

    public function getCollectionClass(): string
    {
        return TagRuleCollection::class;
    }

    /**
     * @return array<string, mixed>
     */
    public function getDefaults(): array
    {
        return ['action' => TagAction::Add->value, 'active' => true, 'position' => 0];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection(array_map(self::api(...), [
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('connection_id', 'connectionId', ConnectionDefinition::class))->addFlags(new Required()),
            (new FkField('rule_id', 'ruleId', RuleDefinition::class))->addFlags(new Required()),
            (new StringField('tag_name', 'tagName'))->addFlags(new Required()),
            new StringField('tag_id', 'tagId', 64),
            (new StringField('action', 'action', 8))->addFlags(new Required()),
            new BoolField('active', 'active'),
            new IntField('position', 'position'),
            new ManyToOneAssociationField('connection', 'connection_id', ConnectionDefinition::class, 'id', false),
            new ManyToOneAssociationField('rule', 'rule_id', RuleDefinition::class, 'id', false),
        ]));
    }

    private static function api(Field $field): Field
    {
        return $field->addFlags(new ApiAware(AdminApiSource::class));
    }
}
