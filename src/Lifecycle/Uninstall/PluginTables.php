<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Lifecycle\Uninstall;

/**
 * Every database table created by a plugin migration. The full uninstall drops exactly these
 * tables, in this order, so list child tables (holding foreign keys) before their parents.
 * There is intentionally no wildcard drop.
 */
final class PluginTables
{
    /**
     * @var list<string>
     */
    public const ALL = [
        'activecampaign_migration_item',
        'activecampaign_migration_run',
        'activecampaign_channel_consent',
        'activecampaign_product_alert',
        'activecampaign_product_alert_state',
        'activecampaign_coupon_assignment',
        'activecampaign_coupon_campaign',
        'activecampaign_list_preference',
        'activecampaign_erasure',
        'activecampaign_log',
        'activecampaign_report_snapshot',
        'activecampaign_report_state',
        'activecampaign_sync_run',
        'activecampaign_crm_account',
        'activecampaign_custom_object_schema',
        'activecampaign_remote_metadata',
        'activecampaign_form_submission',
        'activecampaign_webhook_event',
        'activecampaign_remote_contact',
        'activecampaign_sync_state',
        'activecampaign_cart',
        'activecampaign_contact_event_tag',
        'activecampaign_remote_tag',
        'activecampaign_field_mapping',
        'activecampaign_remote_field',
        'activecampaign_list_mapping',
        'activecampaign_tag_rule',
        'activecampaign_connection_sales_channel',
        'activecampaign_connection',
    ];

    private function __construct()
    {
    }
}
