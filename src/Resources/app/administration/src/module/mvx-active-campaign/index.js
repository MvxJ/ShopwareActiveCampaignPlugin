import './page/mvx-active-campaign-overview';

Shopware.Module.register('mvx-active-campaign', {
    type: 'plugin',
    name: 'mvx-active-campaign',
    title: 'mvx-active-campaign.general.title',
    description: 'mvx-active-campaign.general.description',
    color: '#356ff6',
    icon: 'regular-envelope',

    routes: {
        overview: {
            component: 'mvx-active-campaign-overview',
            path: 'overview',
            meta: {
                parentPath: 'sw.settings.index.plugins',
                privilege: 'mvx_active_campaign.viewer',
            },
        },
    },

    settingsItem: [
        {
            group: 'plugins',
            to: 'mvx.active.campaign.overview',
            icon: 'regular-envelope',
            privilege: 'mvx_active_campaign.viewer',
        },
    ],
});
