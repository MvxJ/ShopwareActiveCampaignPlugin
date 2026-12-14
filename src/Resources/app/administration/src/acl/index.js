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
