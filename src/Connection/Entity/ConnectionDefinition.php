<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Connection\Entity;

use Mvx\ActiveCampaign\Mapping\Field\Entity\FieldMappingDefinition;
use Mvx\ActiveCampaign\Mapping\MailingList\Entity\ListMappingDefinition;
use Mvx\ActiveCampaign\Mapping\Tag\Entity\TagRuleDefinition;
use Mvx\ActiveCampaign\Sync\State\Entity\SyncStateDefinition;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Field;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\WriteProtected;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\System\SalesChannel\SalesChannelDefinition;

/**
 * The API key, the event key and the webhook token are deliberately not fields of this definition: their encrypted
 * values live in unmapped columns that only ConnectionSecretStore touches, so no Admin API read,
 * search, sync or event payload can contain them. Only the last characters are exposed (hints).
 *
 * Mappings and sync state belong to the connection and are removed with it.
 *
 * Fields that describe the verified account state are write protected; they are written by the
 * plugin (system scope) after a connection test.
 */
final class ConnectionDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'activecampaign_connection';

    public const DEFAULT_TAG_PREFIX = 'shopware:';

    public const DEFAULT_IMPORT_MONTHS = 24;

    public const DEFAULT_CART_DELAY_MINUTES = 60;

    public const DEFAULT_CART_MAX_AGE_DAYS = 7;

    public const DEFAULT_CART_LINK_DAYS = 30;

    /** @var array<string, array{int, int}> option => [min, max] */
    public const LIMITS = [
        'ecomImportMonths' => [0, 240],
        'abandonedCartDelayMinutes' => [15, 1440],
        'abandonedCartMaxAgeDays' => [1, 90],
        'abandonedCartLinkDays' => [1, 365],
    ];

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ConnectionEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ConnectionCollection::class;
    }

    /**
     * @return array<string, mixed>
     */
    public function getDefaults(): array
    {
        return [
            'active' => true,
            'status' => ConnectionStatus::Untested->value,
            'doubleOptInMode' => DoubleOptInMode::Shopware->value,
            'syncGuests' => false,
            'contactNote' => true,
            'contactDeleteMode' => ContactDeleteMode::Delete->value,
            'ecomCancelledMode' => EcomCancelledMode::Zero->value,
            'ecomImportMonths' => self::DEFAULT_IMPORT_MONTHS,
            'abandonedCartDelayMinutes' => self::DEFAULT_CART_DELAY_MINUTES,
            'abandonedCartMaxAgeDays' => self::DEFAULT_CART_MAX_AGE_DAYS,
            'abandonedCartLinkDays' => self::DEFAULT_CART_LINK_DAYS,
            'abandonedCartConsent' => AbandonedCartConsent::Newsletter->value,
            'catalogOnlyAvailable' => false,
            'tagPrefix' => self::DEFAULT_TAG_PREFIX,
            'webhookBounceAction' => WebhookBounceAction::Record->value,
            'contactFormSync' => false,
        ];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            self::api((new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required())),
            self::api((new StringField('name', 'name'))->addFlags(new Required())),
            self::api(new BoolField('active', 'active')),
            self::api(self::system((new StringField('api_url', 'apiUrl'))->addFlags(new Required()))),
            self::api(self::system(new StringField('api_key_hint', 'apiKeyHint', 8))),
            self::api(self::system(new StringField('event_key_hint', 'eventKeyHint', 8))),
            self::api(new StringField('tracking_account_id', 'trackingAccountId', 64)),
            self::api(self::system(new StringField('deep_data_connection_id', 'deepDataConnectionId', 64))),
            self::api(self::system(new DateTimeField('deep_data_since', 'deepDataSince'))),
            self::api(self::system(new BoolField('deep_data_adopted', 'deepDataAdopted'))),
            self::api(new StringField('logo_url', 'logoUrl', 1024)),
            self::api(self::system(new StringField('account_name', 'accountName'))),
            self::api(self::system(new StringField('status', 'status', 32))),
            self::api(self::system(new DateTimeField('last_tested_at', 'lastTestedAt'))),
            self::api(self::system(new StringField('last_test_error', 'lastTestError', 1024))),
            self::api(self::system(new JsonField('features', 'features'))),
            self::api(self::system(new DateTimeField('unhealthy_since', 'unhealthySince'))),
            self::api(self::system(new DateTimeField('health_alerted_at', 'healthAlertedAt'))),
            self::api(new StringField('default_list_id', 'defaultListId', 64)),
            self::api(new JsonField('default_tags', 'defaultTags')),
            self::api(new StringField('tag_prefix', 'tagPrefix', 32)),
            self::api(new JsonField('event_tags', 'eventTags')),
            self::api(new StringField('double_opt_in_mode', 'doubleOptInMode', 16)),
            self::api(new JsonField('module_toggles', 'moduleToggles')),
            self::api(new JsonField('event_toggles', 'eventToggles')),
            self::api(new BoolField('sync_guests', 'syncGuests')),
            self::api(new BoolField('contact_note', 'contactNote')),
            self::api(new StringField('contact_delete_mode', 'contactDeleteMode', 16)),
            self::api(new JsonField('personal_data', 'personalData')),
            self::api(new StringField('ecom_cancelled_mode', 'ecomCancelledMode', 16)),
            self::api(new IntField('ecom_import_months', 'ecomImportMonths', 0, 240)),
            self::api(new IntField('abandoned_cart_delay_minutes', 'abandonedCartDelayMinutes', 15, 1440)),
            self::api(new IntField('abandoned_cart_max_age_days', 'abandonedCartMaxAgeDays', 1, 90)),
            self::api(new IntField('abandoned_cart_link_days', 'abandonedCartLinkDays', 1, 365)),
            self::api(new StringField('abandoned_cart_consent', 'abandonedCartConsent', 16)),
            self::api(self::system(new DateTimeField('field_mapping_changed_at', 'fieldMappingChangedAt'))),
            self::api(self::system(new DateTimeField('tag_rules_changed_at', 'tagRulesChangedAt'))),
            self::api(new FkField('catalog_sales_channel_id', 'catalogSalesChannelId', SalesChannelDefinition::class)),
            self::api(new JsonField('catalog_category_ids', 'catalogCategoryIds')),
            self::api(new BoolField('catalog_only_available', 'catalogOnlyAvailable')),
            self::api(self::system(new DateTimeField('catalog_settings_changed_at', 'catalogSettingsChangedAt'))),
            self::api(new JsonField('custom_tracking_events', 'customTrackingEvents')),
            self::api(self::system(new JsonField('tracking_setup', 'trackingSetup'))),
            self::api(self::system(new JsonField('webhook_setup', 'webhookSetup'))),
            self::api(new JsonField('webhook_subscribe_sources', 'webhookSubscribeSources')),
            self::api(new StringField('webhook_bounce_action', 'webhookBounceAction', 16)),
            self::api(new BoolField('contact_form_sync', 'contactFormSync')),
            self::api(new StringField('contact_form_tag', 'contactFormTag')),
            self::api(new JsonField('crm_settings', 'crmSettings')),
            self::api(new JsonField('custom_object_settings', 'customObjectSettings')),
            self::api((new ManyToManyAssociationField(
                'salesChannels',
                SalesChannelDefinition::class,
                ConnectionSalesChannelDefinition::class,
                'connection_id',
                'sales_channel_id',
            ))->addFlags(new CascadeDelete())),
            self::api((new OneToManyAssociationField('fieldMappings', FieldMappingDefinition::class, 'connection_id'))->addFlags(new CascadeDelete())),
            self::api((new OneToManyAssociationField('listMappings', ListMappingDefinition::class, 'connection_id'))->addFlags(new CascadeDelete())),
            self::api((new OneToManyAssociationField('tagRules', TagRuleDefinition::class, 'connection_id'))->addFlags(new CascadeDelete())),
            // Not API aware and without CascadeDelete: a connection can have a sync state for every synced
            // record, so reads stay light and the database foreign key removes the rows on delete.
            new OneToManyAssociationField('syncStates', SyncStateDefinition::class, 'connection_id'),
        ]);
    }

    private static function api(Field $field): Field
    {
        return $field->addFlags(new ApiAware(AdminApiSource::class));
    }

    private static function system(Field $field): Field
    {
        return $field->addFlags(new WriteProtected(Context::SYSTEM_SCOPE));
    }
}
