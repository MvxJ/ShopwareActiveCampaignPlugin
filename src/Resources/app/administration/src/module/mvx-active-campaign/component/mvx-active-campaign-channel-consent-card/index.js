import template from './mvx-active-campaign-channel-consent-card.html.twig';
import { CAPTURE_POINTS, CHANNELS, DEFAULT_SETTINGS, missingFields, settingsBody, validateSettings, warnings } from '../../channel-consents';

/**
 * SMS/WhatsApp consents of a connection (tab "Contacts"): switch, channels, capture points, tags,
 * default country, the experimental SMS list, checkbox texts and the SW_*_CONSENT fields.
 */
Shopware.Component.register('mvx-active-campaign-channel-consent-card', {
    template,

    inject: ['acl', 'mvxActiveCampaignChannelConsentService'],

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
            form: { ...DEFAULT_SETTINGS, texts: {} },
            error: null,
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
            return missingFields(this.status?.fields, this.form.channels);
        },

        channels() {
            return CHANNELS;
        },

        capturePoints() {
            return CAPTURE_POINTS;
        },

        listOptions() {
            return (this.status?.lists || []).map((list) => ({ value: Number(list.id), label: list.name }));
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

            return this.mvxActiveCampaignChannelConsentService.status(this.connectionId)
                .then((status) => this.apply(status))
                .catch((error) => this.notifyError(error))
                .finally(() => {
                    this.isLoading = false;
                });
        },

        apply(status) {
            this.status = status;
            const settings = status.settings || {};
            this.form = { ...DEFAULT_SETTINGS, ...settings, texts: { ...(settings.texts || {}) } };
        },

        toggle(key, value, on) {
            const list = (this.form[key] || []).filter((item) => item !== value);
            this.form[key] = on ? [...list, value] : list;
        },

        onSave() {
            this.error = validateSettings(this.form, this.status?.phoneAllowed !== false);
            if (this.error) {
                return Promise.resolve(null);
            }
            this.isSaving = true;

            return this.mvxActiveCampaignChannelConsentService.saveSettings(this.connectionId, settingsBody(this.form))
                .then((status) => {
                    this.apply(status);
                    this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.channelConsents.saved') });
                })
                .catch((error) => this.notifyError(error))
                .finally(() => {
                    this.isSaving = false;
                });
        },

        onCreateFields() {
            this.isSaving = true;

            return this.mvxActiveCampaignChannelConsentService.createFields(this.connectionId)
                .then((status) => {
                    this.apply(status);
                    this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.channelConsents.fieldsCreated') });
                })
                .catch((error) => this.notifyError(error))
                .finally(() => {
                    this.isSaving = false;
                });
        },

        notifyError(error) {
            const errors = error?.response?.data?.errors || [];
            this.createNotificationError({
                message: errors.map((item) => item.detail).filter(Boolean).join(' ') || this.$tc('mvx-active-campaign.channelConsents.actionFailed'),
            });
        },
    },
});
