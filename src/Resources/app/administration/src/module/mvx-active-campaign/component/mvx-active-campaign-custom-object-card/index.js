import template from './mvx-active-campaign-custom-object-card.html.twig';
import { availabilityNotice, isTypeEnabled, schemaStatus, withTypeEnabled } from '../../custom-objects';

/**
 * Custom objects card of the connection detail: plan notice, one switch per type (saved with the
 * connection), the schema state per type and "Create or update schemas".
 */
Shopware.Component.register('mvx-active-campaign-custom-object-card', {
    template,

    inject: ['mvxActiveCampaignCustomObjectService'],

    mixins: [Shopware.Mixin.getByName('notification')],

    emits: ['update:settings'],

    props: {
        connectionId: {
            type: String,
            required: true,
        },
        settings: {
            type: Object,
            required: true,
        },
        disabled: {
            type: Boolean,
            required: false,
            default: false,
        },
    },

    data() {
        return {
            status: { availability: 'unknown', moduleOn: false, types: [] },
            isLoading: false,
        };
    },

    computed: {
        notice() {
            return availabilityNotice(this.status.availability);
        },
    },

    created() {
        this.load();
    },

    methods: {
        load() {
            this.isLoading = true;

            return this.mvxActiveCampaignCustomObjectService.status(this.connectionId)
                .then((data) => {
                    this.status = data;
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        isEnabled(key) {
            return isTypeEnabled(this.settings, key);
        },

        setEnabled(key, enabled) {
            this.$emit('update:settings', withTypeEnabled(this.settings, key, enabled));
        },

        statusText(type) {
            const status = schemaStatus(type);

            return this.$tc(`mvx-active-campaign.customObjects.schemaStatus.${status.key}`, 0, status.params);
        },

        onProvision() {
            this.isLoading = true;

            return this.mvxActiveCampaignCustomObjectService.provision(this.connectionId)
                .then((data) => {
                    this.status = data;
                    this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.customObjects.provisioned') });
                })
                .catch((error) => {
                    const detail = error?.response?.data?.errors?.[0]?.detail;
                    this.createNotificationError({ message: detail || this.$tc('mvx-active-campaign.connection.error.generic') });
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },
    },
});
