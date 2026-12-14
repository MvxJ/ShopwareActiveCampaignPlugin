import { worstStatus } from '../mvx-active-campaign/sync-status';

// ActiveCampaign tab of the customer detail page (child route added by route middleware, works on 6.6 and
// 6.7) and the sync status column of the customer list. Both need the read privilege of the sync state.
const PRIVILEGE = 'activecampaign_sync_state:read';
// Privacy card (export, erase): additional permission "ActiveCampaign privacy".
const PRIVACY_PRIVILEGE = 'activecampaign_privacy.manage';

Shopware.Component.register('mvx-ac-customer-tab', {
    template: `
<div>
    <mvx-ac-record-tab entity="customer" />
    <mvx-ac-privacy-card v-if="acl.can('${PRIVACY_PRIVILEGE}')" />
</div>`,
    inject: ['acl'],
});

Shopware.Module.register('mvx-ac-customer-detail-tab', {
    type: 'plugin',
    name: 'mvx-ac-customer-detail-tab',
    title: 'mvx-active-campaign.record.title',

    routeMiddleware(next, currentRoute) {
        if (currentRoute.name === 'sw.customer.detail' && !currentRoute.children.some((child) => child.name === 'sw.customer.detail.activecampaign')) {
            currentRoute.children.push({
                name: 'sw.customer.detail.activecampaign',
                path: '/sw/customer/detail/:id/activecampaign',
                component: 'mvx-ac-customer-tab',
                meta: {
                    parentPath: 'sw.customer.index',
                    privilege: PRIVILEGE,
                },
            });
        }
        next(currentRoute);
    },
});

Shopware.Component.override('sw-customer-detail', {
    template: `
{% block sw_customer_detail_content_tab_after %}
{% parent %}
<sw-tabs-item
    v-if="acl.can('${PRIVILEGE}')"
    class="mvx-ac-customer-detail__tab"
    :route="{ name: 'sw.customer.detail.activecampaign', params: { id: $route.params.id } }"
    :title="$tc('mvx-active-campaign.record.tab')"
>
    {{ $tc('mvx-active-campaign.record.tab') }}
</sw-tabs-item>
{% endblock %}`,
});

Shopware.Component.override('sw-customer-list', {
    template: `
{% block sw_customer_list_grid_columns %}
{% parent %}
<template #column-activeCampaignSync="{ item }">
    <mvx-ac-status-badge
        v-if="mvxAcStatus(item)"
        :status="mvxAcStatus(item)"
    />
</template>
{% endblock %}`,

    computed: {
        defaultCriteria() {
            const criteria = this.$super('defaultCriteria');
            if (this.acl.can(PRIVILEGE)) {
                criteria.addAssociation('activeCampaignSyncStates');
            }

            return criteria;
        },
    },

    methods: {
        getCustomerColumns() {
            const columns = this.$super('getCustomerColumns');
            if (this.acl.can(PRIVILEGE)) {
                columns.push({
                    property: 'activeCampaignSync',
                    label: 'mvx-active-campaign.record.column',
                    allowResize: true,
                    sortable: false,
                    visible: true,
                });
            }

            return columns;
        },

        mvxAcStatus(item) {
            const states = item.extensions && item.extensions.activeCampaignSyncStates;

            return worstStatus(states ? Array.from(states) : []);
        },
    },
});
