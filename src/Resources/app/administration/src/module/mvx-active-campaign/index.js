import './mvx-active-campaign.scss';
import './component/mvx-ac-status-badge';
import './page/mvx-active-campaign-dashboard';
import './page/mvx-active-campaign-reports';
import './component/mvx-ac-dashboard-widget';
import './page/mvx-active-campaign-overview';
import './page/mvx-active-campaign-sync-records';
import './component/mvx-active-campaign-sync-record-modal';
import './page/mvx-active-campaign-log';
import './page/mvx-active-campaign-lists';
import './component/mvx-active-campaign-sync-card';
import './component/mvx-ac-record-tab';
import './component/mvx-ac-privacy-card';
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
import './page/mvx-active-campaign-coupons';
import './component/mvx-active-campaign-coupon-modal';
import './component/mvx-active-campaign-coupon-card';
import './page/mvx-active-campaign-product-alerts';
import './component/mvx-active-campaign-product-alert-card';
import './component/mvx-active-campaign-channel-consent-card';
import './page/mvx-active-campaign-migration';
import './component/mvx-active-campaign-crm-card';
import './component/mvx-active-campaign-custom-object-card';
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

    // Marketing > ActiveCampaign. The reports are linked from the dashboard (no own navigation entry).
    routes: {
        dashboard: {
            component: 'mvx-active-campaign-dashboard',
            path: 'dashboard',
            meta: {
                privilege: 'activecampaign.viewer',
            },
        },
        reports: {
            component: 'mvx-active-campaign-reports',
            path: 'reports',
            meta: {
                parentPath: 'mvx.active.campaign.dashboard',
                privilege: 'activecampaign.viewer',
            },
        },
        overview: {
            component: 'mvx-active-campaign-overview',
            path: 'maintenance',
            alias: 'overview',
            meta: {
                parentPath: 'mvx.active.campaign.dashboard',
                privilege: 'activecampaign.viewer',
            },
        },
        syncRecords: {
            component: 'mvx-active-campaign-sync-records',
            path: 'sync-records',
            meta: {
                parentPath: 'mvx.active.campaign.dashboard',
                privilege: 'activecampaign.viewer',
            },
        },
        log: {
            component: 'mvx-active-campaign-log',
            path: 'log',
            meta: {
                parentPath: 'mvx.active.campaign.dashboard',
                privilege: 'activecampaign.viewer',
            },
        },
        lists: {
            component: 'mvx-active-campaign-lists',
            path: 'connection/detail/:id/lists',
            props: {
                default: (route) => ({ connectionId: route.params.id }),
            },
            meta: {
                parentPath: 'mvx.active.campaign.connectionList',
                privilege: 'activecampaign.viewer',
            },
        },
        connectionList: {
            component: 'mvx-active-campaign-connection-list',
            path: 'connection',
            meta: {
                parentPath: 'mvx.active.campaign.dashboard',
                privilege: 'activecampaign.viewer',
            },
        },
        connectionCreate: {
            component: 'mvx-active-campaign-connection-detail',
            path: 'connection/create',
            meta: {
                parentPath: 'mvx.active.campaign.connectionList',
                privilege: 'activecampaign.creator',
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
                privilege: 'activecampaign.viewer',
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
                privilege: 'activecampaign.viewer',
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
                privilege: 'activecampaign.viewer',
            },
        },
        coupons: {
            component: 'mvx-active-campaign-coupons',
            path: 'connection/detail/:id/coupons',
            props: {
                default: (route) => ({ connectionId: route.params.id }),
            },
            meta: {
                parentPath: 'mvx.active.campaign.connectionList',
                privilege: 'activecampaign.viewer',
            },
        },
        migration: {
            component: 'mvx-active-campaign-migration',
            path: 'connection/detail/:id/migration',
            props: {
                default: (route) => ({ connectionId: route.params.id }),
            },
            meta: {
                parentPath: 'mvx.active.campaign.connectionList',
                privilege: 'activecampaign.viewer',
            },
        },
        productAlerts: {
            component: 'mvx-active-campaign-product-alerts',
            path: 'connection/detail/:id/product-alerts',
            props: {
                default: (route) => ({ connectionId: route.params.id }),
            },
            meta: {
                parentPath: 'mvx.active.campaign.connectionList',
                privilege: 'activecampaign.viewer',
            },
        },
    },

    navigation: [
        {
            id: 'mvx-active-campaign',
            label: 'mvx-active-campaign.general.title',
            parent: 'sw-marketing',
            path: 'mvx.active.campaign.dashboard',
            privilege: 'activecampaign.viewer',
            position: 100,
        },
    ],

    settingsItem: [
        {
            group: 'plugins',
            to: 'mvx.active.campaign.dashboard',
            icon: 'regular-envelope',
            privilege: 'activecampaign.viewer',
        },
    ],
});
