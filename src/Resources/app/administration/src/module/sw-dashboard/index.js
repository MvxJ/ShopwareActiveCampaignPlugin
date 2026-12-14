// ActiveCampaign revenue card on the Shopware dashboard, below the welcome cards (block present in
// 6.6 and 6.7). Shown to users who may read the reports and the orders.
Shopware.Component.override('sw-dashboard-index', {
    template: `
{% block sw_dashboard_index_content_info_grid %}
    {% parent %}
    <mvx-ac-dashboard-widget v-if="mvxCanSeeActiveCampaignRevenue" />
{% endblock %}`,

    inject: ['acl'],

    computed: {
        mvxCanSeeActiveCampaignRevenue() {
            return this.acl.can('activecampaign.viewer') && this.acl.can('order:read');
        },
    },
});
