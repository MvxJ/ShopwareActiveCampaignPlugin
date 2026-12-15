import template from './mvx-active-campaign-coupon-modal.html.twig';
import { normalizeKey, validateCampaign } from '../../coupons';

/**
 * Edit modal of a coupon campaign: promotion with individual codes, ActiveCampaign field, pool
 * settings, validity per code, redemption tag and event. Emits save with the request body.
 */
Shopware.Component.register('mvx-active-campaign-coupon-modal', {
    template,

    emits: ['close', 'save'],

    props: {
        campaign: {
            type: Object,
            required: true,
        },
        options: {
            type: Object,
            required: true,
        },
        isSaving: {
            type: Boolean,
            required: false,
            default: false,
        },
    },

    data() {
        return {
            form: { ...this.campaign, redeemedTag: this.campaign.redeemedTag || '' },
            errors: null,
        };
    },

    computed: {
        isNew() {
            return !this.campaign.id;
        },

        promotionOptions() {
            return (this.options.promotions || []).map((promotion) => ({
                value: promotion.id,
                label: promotion.active ? promotion.name : `${promotion.name} (${this.$tc('mvx-active-campaign.coupons.inactive')})`,
            }));
        },

        fieldOptions() {
            return (this.options.fields || []).map((field) => ({ value: field.id, label: `${field.title} (%${field.perstag}%)` }));
        },
    },

    methods: {
        onKeyBlur() {
            this.form.key = normalizeKey(this.form.key);
        },

        onSave() {
            this.errors = validateCampaign(this.form, this.isNew);
            if (this.errors) {
                return;
            }
            const body = {
                name: this.form.name,
                promotionId: this.form.promotionId || null,
                fieldId: this.form.fieldId || null,
                lowWatermark: Number(this.form.lowWatermark) || 0,
                refillBatch: Number(this.form.refillBatch),
                maxCodes: this.form.maxCodes ? Number(this.form.maxCodes) : null,
                codeTtlDays: this.form.codeTtlDays ? Number(this.form.codeTtlDays) : null,
                redeemedTag: (this.form.redeemedTag || '').trim() || null,
                trackRedeemed: this.form.trackRedeemed,
                active: this.form.active,
            };
            this.$emit('save', this.isNew ? { ...body, key: this.form.key } : body);
        },
    },
});
