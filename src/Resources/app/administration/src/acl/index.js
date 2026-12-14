// One key for the whole ActiveCampaign module (Marketing > ActiveCampaign). Viewers see the dashboard,
// connections, mappings, sync records and the log; editors change configuration and start syncs.
// The admin routes check the entity privileges below (e.g. activecampaign_connection:update).
Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions',
    parent: 'marketing',
    key: 'activecampaign',
    roles: {
        viewer: {
            privileges: [
                'activecampaign_connection:read',
                'activecampaign_connection_sales_channel:read',
                'activecampaign_field_mapping:read',
                'activecampaign_list_mapping:read',
                'activecampaign_tag_rule:read',
                'activecampaign_sync_state:read',
                'activecampaign_log:read',
                'customer:read',
                'order:read',
                'product:read',
                'newsletter_recipient:read',
                'rule:read',
                'rule_condition:read',
                'sales_channel:read',
                'sales_channel_domain:read',
                'language:read',
                'customer_group:read',
                'system_config:read',
            ],
            dependencies: [],
        },
        editor: {
            privileges: [
                'activecampaign_connection:update',
                'activecampaign_connection_sales_channel:create',
                'activecampaign_connection_sales_channel:delete',
                'activecampaign_field_mapping:create',
                'activecampaign_field_mapping:update',
                'activecampaign_field_mapping:delete',
                'activecampaign_list_mapping:create',
                'activecampaign_list_mapping:update',
                'activecampaign_list_mapping:delete',
                'activecampaign_tag_rule:create',
                'activecampaign_tag_rule:update',
                'activecampaign_tag_rule:delete',
            ],
            dependencies: ['activecampaign.viewer'],
        },
        creator: {
            privileges: ['activecampaign_connection:create'],
            dependencies: ['activecampaign.viewer', 'activecampaign.editor'],
        },
        deleter: {
            privileges: ['activecampaign_connection:delete'],
            dependencies: ['activecampaign.viewer'],
        },
    },
});

// Additional permission "ActiveCampaign privacy": export and erase the ActiveCampaign data of a customer
// (GDPR access and erasure requests). Viewers and editors of the module do not have it.
Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'additional_permissions',
    parent: null,
    key: 'activecampaign_privacy',
    roles: {
        manage: {
            privileges: ['mvx_active_campaign:privacy', 'customer:read', 'activecampaign_connection:read', 'activecampaign_sync_state:read'],
            dependencies: [],
        },
    },
});

// Viewers of customers, orders and products may read the ActiveCampaign sync state of the records
// (association activeCampaignSyncStates).
[
    { key: 'customer', parent: 'customers' },
    { key: 'order', parent: 'orders' },
    { key: 'product', parent: 'catalogues' },
].forEach(({ key, parent }) => {
    Shopware.Service('privileges').addPrivilegeMappingEntry({
        category: 'permissions',
        parent,
        key,
        roles: {
            viewer: {
                privileges: ['activecampaign_sync_state:read'],
                dependencies: [],
            },
        },
    });
});

// CMS editors pick the connection, lists, automations and forms of the ActiveCampaign form elements.
Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions',
    parent: 'content',
    key: 'cms',
    roles: {
        viewer: {
            privileges: ['activecampaign_connection:read', 'activecampaign_connection_sales_channel:read'],
            dependencies: [],
        },
    },
});
