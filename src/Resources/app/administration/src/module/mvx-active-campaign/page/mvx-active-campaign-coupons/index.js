import template from './mvx-active-campaign-coupons.html.twig';
import './mvx-active-campaign-coupons.scss';
import { needsAttention, normalizeKey, perstagOf, statusVariant, validateCampaign } from '../../coupons';

const EMPTY = {
    key: '',
    name: '',
    promotionId: null,
    fieldId: null,
    lowWatermark: 50,
    refillBatch: 200,
    maxCodes: null,
    codeTtlDays: null,
    redeemedTag: '',
    trackRedeemed: true,
    active: true,
};

/**
 * Coupon campaigns of a connection: pools and codes given out, the edit modal (promotion with
 * individual codes, ActiveCampaign field, pool settings, redemption tag and event) and the URL for
 * the webhook action of automations.
 */
Shopware.Component.register('mvx-active-campaign-coupons', {
    template,

    inject: ['acl', 'mvxActiveCampaignCouponService'],

    mixins: [Shopware.Mixin.getByName('notification')],

    props: {
        connectionId: {
            type: String,
            required: true,
        },
    },

    data() {
        return {
            campaigns: [],
            moduleOn: true,
            baseUrlWarning: null,
            options: { promotions: [], fields: [] },
            editing: null,
            errors: null,
            urls: {},
            isLoading: false,
            isWorking: false,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    computed: {
        canEdit() {
            return this.acl.can('activecampaign.editor');
        },

        attention() {
            return this.campaigns.filter(needsAttention);
        },

        promotionOptions() {
            return this.options.promotions.map((promotion) => ({
                value: promotion.id,
                label: promotion.active ? promotion.name : `${promotion.name} (${this.$tc('mvx-active-campaign.coupons.inactive')})`,
            }));
        },

        fieldOptions() {
            return this.options.fields.map((field) => ({ value: field.id, label: `${field.title} (%${field.perstag}%)` }));
        },

        isNew() {
            return !this.editing?.id;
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

            return Promise.all([
                this.mvxActiveCampaignCouponService.list(this.connectionId),
                this.mvxActiveCampaignCouponService.options(this.connectionId),
            ])
                .then(([list, options]) => {
                    this.campaigns = list.campaigns || [];
                    this.moduleOn = list.moduleOn !== false;
                    this.baseUrlWarning = list.baseUrlWarning || null;
                    this.options = { promotions: options.promotions || [], fields: options.fields || [] };
                })
                .catch((error) => this.notifyError(error))
                .finally(() => {
                    this.isLoading = false;
                });
        },

        statusVariant,

        perstag(campaign) {
            return campaign.perstag || perstagOf(campaign.key);
        },

        statusText(campaign) {
            const status = this.$tc(`mvx-active-campaign.coupons.status.${campaign.status}`);

            return campaign.statusReason ? `${status}: ${this.$tc(`mvx-active-campaign.coupons.reason.${campaign.statusReason}`)}` : status;
        },

        onCreate() {
            this.errors = null;
            this.editing = { ...EMPTY };
        },

        onEdit(campaign) {
            this.errors = null;
            this.editing = {
                ...EMPTY,
                ...campaign,
                redeemedTag: campaign.redeemedTag || '',
            };
        },

        onKeyBlur() {
            this.editing.key = normalizeKey(this.editing.key);
        },

        onSave() {
            this.errors = validateCampaign(this.editing, this.isNew);
            if (this.errors) {
                return Promise.resolve();
            }
            const payload = {
                name: this.editing.name,
                promotionId: this.editing.promotionId || null,
                fieldId: this.editing.fieldId || null,
                lowWatermark: Number(this.editing.lowWatermark) || 0,
                refillBatch: Number(this.editing.refillBatch),
                maxCodes: this.editing.maxCodes ? Number(this.editing.maxCodes) : null,
                codeTtlDays: this.editing.codeTtlDays ? Number(this.editing.codeTtlDays) : null,
                redeemedTag: (this.editing.redeemedTag || '').trim() || null,
                trackRedeemed: this.editing.trackRedeemed,
                active: this.editing.active,
            };
            const request = this.isNew
                ? this.mvxActiveCampaignCouponService.create(this.connectionId, { ...payload, key: this.editing.key })
                : this.mvxActiveCampaignCouponService.update(this.connectionId, this.editing.id, payload);

            return this.run(() => request, this.$tc('mvx-active-campaign.coupons.saved')).then((result) => {
                if (result) {
                    this.editing = null;
                    this.load();
                }
            });
        },

        onDelete(campaign) {
            return this.run(
                () => this.mvxActiveCampaignCouponService.remove(this.connectionId, campaign.id),
                this.$tc('mvx-active-campaign.coupons.deleted'),
            ).then(() => this.load());
        },

        onRefill(campaign) {
            return this.run(
                () => this.mvxActiveCampaignCouponService.refill(this.connectionId, campaign.id),
                this.$tc('mvx-active-campaign.coupons.refilled'),
            ).then(() => this.load());
        },

        onCreateField(campaign) {
            return this.run(
                () => this.mvxActiveCampaignCouponService.createField(this.connectionId, campaign.id),
                this.$tc('mvx-active-campaign.coupons.fieldCreated'),
            ).then(() => this.load());
        },

        onShowUrl(campaign) {
            return this.run(() => this.mvxActiveCampaignCouponService.url(this.connectionId, campaign.id)).then((result) => {
                if (result?.url) {
                    this.urls = { ...this.urls, [campaign.id]: result.url };
                }
            });
        },

        onCopy(text) {
            return navigator.clipboard?.writeText(text).then(() => {
                this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.coupons.copied') });
            });
        },

        run(action, successMessage = null) {
            this.isWorking = true;

            return action()
                .then((result) => {
                    if (successMessage) {
                        this.createNotificationSuccess({ message: successMessage });
                    }

                    return result || true;
                })
                .catch((error) => {
                    this.notifyError(error);

                    return null;
                })
                .finally(() => {
                    this.isWorking = false;
                });
        },

        notifyError(error) {
            const errors = error?.response?.data?.errors || [];
            this.createNotificationError({
                message: errors.map((item) => item.detail).filter(Boolean).join(' ') || this.$tc('mvx-active-campaign.coupons.actionFailed'),
            });
        },
    },
});
