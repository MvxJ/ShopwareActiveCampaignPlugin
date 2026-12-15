import template from './sw-cms-el-config-mvx-ac-form.html.twig';
import { STANDARD_TARGETS, fieldRow, normalizeRows } from '../../../form-config';

const { Mixin } = Shopware;

/**
 * Settings of the native form elements (also used by the newsletter element): connection, fields,
 * list, tags, coupon campaign, automation, consent, SMS/WhatsApp checkboxes, texts and visibility.
 */
Shopware.Component.register('sw-cms-el-config-mvx-ac-form', {
    template,

    mixins: [Mixin.getByName('cms-element'), Mixin.getByName('mvx-ac-cms-connection')],

    data() {
        return {
            newTarget: null,
        };
    },

    computed: {
        rows() {
            return this.element.config.fields.value;
        },

        remoteFields() {
            return (this.acOptions && this.acOptions.fields ? this.acOptions.fields : []).filter((field) => field.type !== 'hidden');
        },

        listOptions() {
            return (this.acOptions ? this.acOptions.lists : []).map((list) => ({ value: String(list.id), label: list.name }));
        },

        couponCampaignOptions() {
            return (this.acOptions?.couponCampaigns || [])
                .filter((campaign) => campaign.active || campaign.id === this.element.config.couponCampaignId?.value)
                .map((campaign) => ({ value: campaign.id, label: `${campaign.name} (${campaign.key})` }));
        },

        automationOptions() {
            return (this.acOptions ? this.acOptions.automations : []).map((automation) => ({ value: String(automation.id), label: automation.name }));
        },

        targetOptions() {
            const used = this.rows.map((row) => row.target);
            const standard = STANDARD_TARGETS.map((target) => ({ value: target, label: this.targetLabel(target) }));
            const custom = this.remoteFields.map((field) => ({ value: `field:${field.id}`, label: field.title }));

            return [...standard, ...custom].filter((option) => !used.includes(option.value));
        },

        widthOptions() {
            return ['full', 'half'].map((width) => ({ value: width, label: this.$tc(`mvx-active-campaign.cms.config.width.${width}`) }));
        },

        channelConsentOptions() {
            return ['off', 'sms', 'sms_whatsapp'].map((value) => ({ value, label: this.$tc(`mvx-active-campaign.cms.config.channelConsentMode.${value}`) }));
        },

        channelConsentNeedsPhone() {
            const mode = this.element.config.channelConsent?.value || 'off';

            return mode !== 'off' && !this.rows.some((row) => row.target === 'phone');
        },

        visibilityOptions() {
            return ['all', 'guests', 'notSubscribed'].map((value) => ({ value, label: this.$tc(`mvx-active-campaign.cms.config.visibility.${value}`) }));
        },
    },

    created() {
        this.initElementConfig(this.element.type);
        this.element.config.fields.value = normalizeRows(this.element.config.fields.value, this.element.type);
        this.loadConnections();
    },

    methods: {
        targetLabel(target) {
            if (STANDARD_TARGETS.includes(target)) {
                return this.$tc(`mvx-active-campaign.cms.config.target.${target}`);
            }
            const id = Number(String(target).replace('field:', ''));
            const field = this.remoteFields.find((remote) => remote.id === id);

            return field ? field.title : target;
        },

        addRow() {
            if (!this.newTarget) {
                return;
            }
            this.element.config.fields.value = [...this.rows, fieldRow(this.newTarget)];
            this.newTarget = null;
        },

        removeRow(index) {
            if (index === 0) {
                return;
            }
            this.element.config.fields.value = this.rows.filter((row, i) => i !== index);
        },

        moveRow(index, direction) {
            const target = index + direction;
            if (index === 0 || target < 1 || target >= this.rows.length) {
                return;
            }
            const rows = [...this.rows];
            [rows[index], rows[target]] = [rows[target], rows[index]];
            this.element.config.fields.value = rows;
        },

        updateRow(index, key, value) {
            const rows = [...this.rows];
            rows[index] = { ...rows[index], [key]: value };
            this.element.config.fields.value = normalizeRows(rows);
        },

        onListChange(value) {
            this.element.config.listId.value = value || null;
            if (value) {
                this.element.config.consent.value = true;
            }
        },
    },
});
