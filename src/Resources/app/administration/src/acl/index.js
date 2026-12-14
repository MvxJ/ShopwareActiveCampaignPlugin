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
