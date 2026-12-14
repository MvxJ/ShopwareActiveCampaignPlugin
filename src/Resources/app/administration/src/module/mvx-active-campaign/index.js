import './page/mvx-active-campaign-overview';
import './page/mvx-active-campaign-connection-list';
import './page/mvx-active-campaign-connection-detail';
import './component/mvx-active-campaign-connection-delete-modal';
import './component/mvx-active-campaign-contact-report';
import './page/mvx-active-campaign-field-mapping';
import './component/mvx-active-campaign-field-mapping-card';
import './component/mvx-active-campaign-field-mapping-modal';
import './component/mvx-active-campaign-field-create-modal';
import './component/mvx-active-campaign-field-preview-modal';
import './page/mvx-active-campaign-tags';
import './component/mvx-active-campaign-tag-card';
import './component/mvx-active-campaign-crm-card';
import './extension/sw-settings-rule-detail-assignments';
import './rule';
import './rule-awareness';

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
        connectionList: {
            component: 'mvx-active-campaign-connection-list',
            path: 'connection',
            meta: {
                parentPath: 'mvx.active.campaign.overview',
                privilege: 'mvx_active_campaign_connection.viewer',
            },
        },
        connectionCreate: {
            component: 'mvx-active-campaign-connection-detail',
            path: 'connection/create',
            meta: {
                parentPath: 'mvx.active.campaign.connectionList',
                privilege: 'mvx_active_campaign_connection.creator',
            },
        },
        connectionDetail: {
            component: 'mvx-active-campaign-connection-detail',
            path: 'connection/detail/:id',
            props: {
                default: (route) => ({ connectionId: route.params.id }),
            },
            meta: {
                parentPath: 'mvx.active.campaign.connectionList',
                privilege: 'mvx_active_campaign_connection.viewer',
            },
        },
        fieldMapping: {
            component: 'mvx-active-campaign-field-mapping',
            path: 'connection/detail/:id/fields',
            props: {
                default: (route) => ({ connectionId: route.params.id }),
            },
            meta: {
                parentPath: 'mvx.active.campaign.connectionList',
                privilege: 'mvx_active_campaign_connection.viewer',
            },
        },
        tags: {
            component: 'mvx-active-campaign-tags',
            path: 'connection/detail/:id/tags',
            props: {
                default: (route) => ({ connectionId: route.params.id }),
            },
            meta: {
                parentPath: 'mvx.active.campaign.connectionList',
                privilege: 'mvx_active_campaign_connection.viewer',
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
