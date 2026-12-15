import template from './mvx-active-campaign-product-alert-card.html.twig';
import { DEFAULT_SETTINGS, missingFields, settingsBody, validateSettings, warnings } from '../../product-alerts';

/**
 * Product alert settings of a connection (tab "Notifications"): types, threshold, wishlists,
 * double opt-in, consent, notification list, timings and the SW_ALERT_* fields.
 */
Shopware.Component.register('mvx-active-campaign-product-alert-card', {
    template,

    inject: ['acl', 'mvxActiveCampaignProductAlertService'],

    mixins: [Shopware.Mixin.getByName('notification')],

    props: {
        connectionId: {
            type: String,
            required: true,
        },
    },

    data() {
        return {
            status: null,
            form: { ...DEFAULT_SETTINGS },
            errors: null,
            isLoading: false,
            isSaving: false,
        };
    },

    computed: {
        canEdit() {
            return this.acl.can('activecampaign.editor');
        },

        warnings() {
            return warnings(this.status);
        },

        missingFields() {
            return missingFields(this.status?.fields);
        },

        listOptions() {
            return (this.status?.lists || []).map((list) => ({ value: Number(list.id), label: list.name }));
        },

        doubleOptInOptions() {
            return ['guests', 'always', 'never'].map((value) => ({ value, label: this.$tc(`mvx-active-campaign.productAlerts.doubleOptIn.${value}`) }));
        },

        consentOptions() {
            return ['transactional', 'marketing_optional', 'marketing_required'].map((value) => ({ value, label: this.$tc(`mvx-active-campaign.productAlerts.consent.${value}`) }));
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

            return this.mvxActiveCampaignProductAlertService.status(this.connectionId)
                .then((status) => this.apply(status))
                .catch((error) => this.notifyError(error))
                .finally(() => {
                    this.isLoading = false;
                });
        },

        apply(status) {
            this.status = status;
            this.form = { ...DEFAULT_SETTINGS, ...(status.settings || {}) };
        },

        onSave() {
            this.errors = validateSettings(this.form);
            if (this.errors) {
                return Promise.resolve(null);
            }
            this.isSaving = true;

            return this.mvxActiveCampaignProductAlertService.saveSettings(this.connectionId, settingsBody(this.form))
                .then((status) => {
                    this.apply(status);
                    this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.productAlerts.saved') });
                })
                .catch((error) => this.notifyError(error))
                .finally(() => {
                    this.isSaving = false;
                });
        },

        onCreateFields() {
            this.isSaving = true;

            return this.mvxActiveCampaignProductAlertService.createFields(this.connectionId)
                .then((status) => {
                    this.apply(status);
                    this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.productAlerts.fieldsCreated') });
                })
                .catch((error) => this.notifyError(error))
                .finally(() => {
                    this.isSaving = false;
                });
        },

        fieldError(key) {
            return this.errors && this.errors[key] ? { detail: this.$tc(`mvx-active-campaign.productAlerts.error.${this.errors[key]}`) } : null;
        },

        notifyError(error) {
            const errors = error?.response?.data?.errors || [];
            this.createNotificationError({
                message: errors.map((item) => item.detail).filter(Boolean).join(' ') || this.$tc('mvx-active-campaign.productAlerts.actionFailed'),
            });
        },
    },
});
