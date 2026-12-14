Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions',
    parent: 'settings',
    key: 'mvx_active_campaign',
    roles: {
        viewer: {
            privileges: ['system_config:read'],
            dependencies: [],
        },
    },
});

Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions',
    parent: 'settings',
    key: 'mvx_active_campaign_connection',
    roles: {
        viewer: {
            privileges: [
                'activecampaign_connection:read',
                'activecampaign_connection_sales_channel:read',
                'activecampaign_field_mapping:read',
                'activecampaign_list_mapping:read',
                'activecampaign_tag_rule:read',
                'rule:read',
                'rule_condition:read',
                'activecampaign_sync_state:read',
                'sales_channel:read',
                'sales_channel_domain:read',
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
            dependencies: ['mvx_active_campaign_connection.viewer'],
        },
        creator: {
            privileges: ['activecampaign_connection:create'],
            dependencies: ['mvx_active_campaign_connection.viewer', 'mvx_active_campaign_connection.editor'],
        },
        deleter: {
            privileges: ['activecampaign_connection:delete'],
            dependencies: ['mvx_active_campaign_connection.viewer'],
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
