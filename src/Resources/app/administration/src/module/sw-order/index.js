import { worstStatus } from '../mvx-active-campaign/sync-status';

// ActiveCampaign tab of the order detail page (child route added by route middleware, works on 6.6 and
// 6.7) and the sync status column of the order list. Both need the read privilege of the sync state.
const PRIVILEGE = 'activecampaign_sync_state:read';

Shopware.Component.register('mvx-ac-order-tab', {
    template: '<mvx-ac-record-tab entity="order" />',
});

Shopware.Module.register('mvx-ac-order-detail-tab', {
    type: 'plugin',
    name: 'mvx-ac-order-detail-tab',
    title: 'mvx-active-campaign.record.title',

    routeMiddleware(next, currentRoute) {
        if (currentRoute.name === 'sw.order.detail' && !currentRoute.children.some((child) => child.name === 'sw.order.detail.activecampaign')) {
            currentRoute.children.push({
                name: 'sw.order.detail.activecampaign',
                path: '/sw/order/detail/:id/activecampaign',
                component: 'mvx-ac-order-tab',
                meta: {
                    parentPath: 'sw.order.index',
                    privilege: PRIVILEGE,
                },
            });
        }
        next(currentRoute);
    },
});

Shopware.Component.override('sw-order-detail', {
    template: `
{% block sw_order_detail_content_tabs_extension %}
{% parent %}
<sw-tabs-item
    v-if="acl.can('${PRIVILEGE}')"
    class="mvx-ac-order-detail__tab"
    :route="{ name: 'sw.order.detail.activecampaign', params: { id: $route.params.id } }"
    :title="$tc('mvx-active-campaign.record.tab')"
>
    {{ $tc('mvx-active-campaign.record.tab') }}
</sw-tabs-item>
{% endblock %}`,
});

Shopware.Component.override('sw-order-list', {
    template: `
{% block sw_order_list_grid_columns %}
{% parent %}
<template #column-activeCampaignSync="{ item }">
    <mvx-ac-status-badge
        v-if="mvxAcStatus(item)"
        :status="mvxAcStatus(item)"
    />
</template>
{% endblock %}`,

    computed: {
        orderCriteria() {
            const criteria = this.$super('orderCriteria');
            if (this.acl.can(PRIVILEGE)) {
                criteria.addAssociation('activeCampaignSyncStates');
            }

            return criteria;
        },
    },

    methods: {
        getOrderColumns() {
            const columns = this.$super('getOrderColumns');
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
