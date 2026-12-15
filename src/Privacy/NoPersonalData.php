<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy;

/**
 * Plugin tables without personal data (configuration, ActiveCampaign metadata, aggregated reports,
 * company accounts) and tables kept on purpose after an erasure. Every other table of
 * Lifecycle\Uninstall\PluginTables::ALL needs a Privacy\Erasure\LocalDataEraserInterface.
 */
final class NoPersonalData
{
    /**
     * @var list<string>
     */
    public const TABLES = [
        'activecampaign_connection',
        'activecampaign_connection_sales_channel',
        'activecampaign_field_mapping',
        'activecampaign_list_mapping',
        'activecampaign_tag_rule',
        'activecampaign_remote_field',
        'activecampaign_remote_tag',
        'activecampaign_remote_metadata',
        'activecampaign_report_snapshot',
        'activecampaign_report_state',
        'activecampaign_sync_run',
        // CRM accounts are companies (name and VAT id), linked to ActiveCampaign account ids only
        'activecampaign_crm_account',
        // ActiveCampaign schema ids and slugs of the custom object types
        'activecampaign_custom_object_schema',
        // coupon campaigns: promotion, field and pool settings
        'activecampaign_coupon_campaign',
        // product alerts: last seen availability and price per product, sales channel and currency
        'activecampaign_product_alert_state',
        // migration runs: mode, cursor, counts and the detected integrations (the report lines are erased)
        'activecampaign_migration_run',
    ];

    /**
     * Kept after an erasure by design: the keyed e-mail hash honours the erasure (no re-creation).
     *
     * @var list<string>
     */
    public const KEPT_FOR_ERASURE = [
        'activecampaign_erasure',
    ];

    private function __construct()
    {
    }
}
