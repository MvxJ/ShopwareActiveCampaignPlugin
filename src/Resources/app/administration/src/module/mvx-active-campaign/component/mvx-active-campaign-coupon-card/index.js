import template from './mvx-active-campaign-coupon-card.html.twig';
import { needsAttention } from '../../coupons';

/**
 * Coupon summary on the connection page: number of campaigns, campaigns that need attention and
 * the link to the coupon page.
 */
Shopware.Component.register('mvx-active-campaign-coupon-card', {
    template,

    inject: ['mvxActiveCampaignCouponService'],

    props: {
        connectionId: {
            type: String,
            required: true,
        },
    },

    data() {
        return {
            campaigns: [],
            isLoading: false,
        };
    },

    computed: {
        attention() {
            return this.campaigns.filter(needsAttention);
        },
    },

    watch: {
        connectionId() {
            this.load();
        },
    },

    created() {
        this.load();
    },

    methods: {
        load() {
            this.isLoading = true;

            return this.mvxActiveCampaignCouponService.list(this.connectionId)
                .then((result) => {
                    this.campaigns = result.campaigns || [];
                })
                .catch(() => {
                    this.campaigns = [];
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },
    },
});
