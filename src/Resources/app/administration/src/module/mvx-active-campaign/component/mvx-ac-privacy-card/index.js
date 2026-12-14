import template from './mvx-ac-privacy-card.html.twig';

/**
 * "Privacy" card of the customer's ActiveCampaign tab: consents (newsletter per sales channel,
 * ActiveCampaign list statuses), earlier erasures, stored data, the export of everything the plugin
 * knows about the customer (JSON download) and "Erase ActiveCampaign data" (right to erasure; the
 * customer stays in Shopware). Needs the additional permission "ActiveCampaign privacy".
 */
Shopware.Component.register('mvx-ac-privacy-card', {
    template,

    inject: ['mvxActiveCampaignAdminService'],

    mixins: [Shopware.Mixin.getByName('notification')],

    data() {
        return {
            overview: null,
            isLoading: true,
            isExporting: false,
            showEraseModal: false,
            isErasing: false,
            eraseMode: 'delete',
            confirmEmail: '',
            eraseResult: null,
        };
    },

    computed: {
        customerId() {
            return this.$route.params.id;
        },

        email() {
            return this.overview && this.overview.emails ? this.overview.emails[0] || '' : '';
        },

        newsletter() {
            return this.overview ? this.overview.consents.newsletter.shopware : [];
        },

        listStatuses() {
            if (!this.overview) {
                return [];
            }

            return this.overview.consents.newsletter.activeCampaignLists.flatMap((entry) => Object.entries(entry.lists || {})
                .map(([list, value]) => ({ list, status: value && typeof value === 'object' ? value.status : value })));
        },

        storedCounts() {
            if (!this.overview) {
                return [];
            }

            return Object.entries(this.overview.counts).filter(([, count]) => count > 0);
        },

        modeOptions() {
            return ['delete', 'anonymize', 'keep'].map((value) => ({
                value,
                label: this.$tc(`mvx-active-campaign.privacy.modes.${value}`),
            }));
        },

        canErase() {
            return this.email !== '' && this.confirmEmail.trim().toLowerCase() === this.email.toLowerCase();
        },
    },

    created() {
        this.load();
    },

    methods: {
        load() {
            this.isLoading = true;

            return this.mvxActiveCampaignAdminService.getPrivacyOverview(this.customerId)
                .then((overview) => {
                    this.overview = overview;
                })
                .catch(() => {
                    this.overview = null;
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        exportData() {
            this.isExporting = true;

            return this.mvxActiveCampaignAdminService.exportPrivacyData(this.customerId)
                .then((data) => {
                    const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
                    const link = document.createElement('a');
                    link.href = URL.createObjectURL(blob);
                    link.download = `activecampaign-data-${this.customerId}.json`;
                    link.click();
                    URL.revokeObjectURL(link.href);
                })
                .catch(() => this.createNotificationError({ message: this.$tc('mvx-active-campaign.privacy.exportFailed') }))
                .finally(() => {
                    this.isExporting = false;
                });
        },

        openErase() {
            this.eraseMode = 'delete';
            this.confirmEmail = '';
            this.eraseResult = null;
            this.showEraseModal = true;
        },

        erase() {
            if (!this.canErase) {
                return Promise.resolve();
            }
            this.isErasing = true;

            return this.mvxActiveCampaignAdminService.erasePrivacyData(this.customerId, this.eraseMode)
                .then((result) => {
                    this.eraseResult = result;
                    this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.privacy.erased') });

                    return this.load();
                })
                .catch(() => this.createNotificationError({ message: this.$tc('mvx-active-campaign.privacy.eraseFailed') }))
                .finally(() => {
                    this.isErasing = false;
                });
        },

        formatDate(value) {
            return value ? Shopware.Utils.format.date(value) : '–';
        },
    },
});
