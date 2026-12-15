<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Mapping\MailingList\Entity;

use Mvx\ActiveCampaign\Connection\Entity\ConnectionDefinition;
use Mvx\ActiveCampaign\Mapping\MailingList\ListAudience;
use Shopware\Core\Checkout\Customer\Aggregate\CustomerGroup\CustomerGroupDefinition;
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
use Shopware\Core\System\Language\LanguageDefinition;
use Shopware\Core\System\SalesChannel\SalesChannelDefinition;

/**
 * Additive rule "contacts of this audience, sales channel, language and customer group go on this
 * list"; an empty condition matches every value. See ListMappingMatcher.
 *
 * customerManageable lists appear in the customer preferences (account page, Store API) and, with
 * offerAtSignup, at registration and checkout; labels are {languageId: {label, description}}.
 *
 * Sales channel, language and customer group are plain foreign keys (database cascade on delete)
 * without associations, so no core definition has to be extended.
 */
final class ListMappingDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'activecampaign_list_mapping';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ListMappingEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ListMappingCollection::class;
    }

    /**
     * @return array<string, mixed>
     */
    public function getDefaults(): array
    {
        return ['audience' => ListAudience::Any->value, 'active' => true, 'requiresConsent' => true, 'customerManageable' => false, 'offerAtSignup' => false, 'position' => 0];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection(array_map(self::api(...), [
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('connection_id', 'connectionId', ConnectionDefinition::class))->addFlags(new Required()),
            (new StringField('audience', 'audience', 16))->addFlags(new Required()),
            new FkField('sales_channel_id', 'salesChannelId', SalesChannelDefinition::class),
            new FkField('language_id', 'languageId', LanguageDefinition::class),
            new FkField('customer_group_id', 'customerGroupId', CustomerGroupDefinition::class),
            (new StringField('list_id', 'listId', 64))->addFlags(new Required()),
            new StringField('list_name', 'listName'),
            new BoolField('requires_consent', 'requiresConsent'),
            new BoolField('active', 'active'),
            new BoolField('customer_manageable', 'customerManageable'),
            new BoolField('offer_at_signup', 'offerAtSignup'),
            new IntField('position', 'position'),
            new JsonField('labels', 'labels'),
            new ManyToOneAssociationField('connection', 'connection_id', ConnectionDefinition::class, 'id', false),
        ]));
    }

    private static function api(Field $field): Field
    {
        return $field->addFlags(new ApiAware(AdminApiSource::class));
    }
}
