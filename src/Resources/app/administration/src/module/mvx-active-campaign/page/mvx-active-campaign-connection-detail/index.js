import template from './mvx-active-campaign-connection-detail.html.twig';
import './mvx-active-campaign-connection-detail.scss';

const { Criteria } = Shopware.Data;

const MODULE_FEATURES = {
    deepData: 'deepData',
    productCatalog: 'deepData',
    abandonedCart: 'deepData',
    customObjects: 'customObjects',
    crm: 'crm',
};

const ENABLED_BY_DEFAULT = ['contacts'];

function emptyForm() {
    return {
        id: null,
        name: '',
        active: true,
        apiUrl: '',
        apiKey: '',
        eventKey: '',
        trackingAccountId: '',
        salesChannelIds: [],
        defaultListId: '',
        defaultTags: [],
        doubleOptInMode: 'shopware',
        moduleToggles: {},
        eventToggles: {},
        logoUrl: '',
        syncGuests: false,
        contactNote: true,
        contactDeleteMode: 'delete',
        personalData: { names: true, phone: true, identifyVisitors: true },
        ecomCancelledMode: 'zero',
        ecomImportMonths: 24,
        abandonedCartDelayMinutes: 60,
        abandonedCartMaxAgeDays: 7,
        abandonedCartLinkDays: 30,
        abandonedCartConsent: 'newsletter',
        catalogSalesChannelId: null,
        catalogCategoryIds: [],
        catalogOnlyAvailable: false,
        customTrackingEvents: [],
        webhookSubscribeSources: ['public'],
        webhookBounceAction: 'record',
        contactFormSync: false,
        contactFormTag: '',
        crmSettings: emptyCrmSettings(),
        customObjectSettings: {},
    };
}

function emptyCrmSettings() {
    return {
        pipelineId: null,
        defaultStageId: null,
        stageRules: [],
        dealScope: 'b2b',
        minAmount: null,
        dealOwnerId: null,
        taskThreshold: null,
        taskDueDays: 2,
        taskAssigneeId: null,
        taskTypeId: null,
        accountsEnabled: true,
    };
}

// Client-side tabs of the detail page; every card stays in this component, so saving is unchanged.
const TABS = ['general', 'contacts', 'ecommerce', 'customObjects', 'tracking', 'forms', 'notifications', 'sync'];

Shopware.Component.register('mvx-active-campaign-connection-detail', {
    template,

    inject: [
        'repositoryFactory',
        'acl',
        'mvxActiveCampaignConnectionService',
        'mvxActiveCampaignStatusService',
        'mvxActiveCampaignReindexService',
        'mvxActiveCampaignSyncReportService',
        'mvxActiveCampaignFormService',
        'systemConfigApiService',
    ],

    mixins: [Shopware.Mixin.getByName('notification')],

    props: {
        connectionId: {
            type: String,
            required: false,
            default: null,
        },
    },

    data() {
        return {
            activeTab: TABS.includes(this.$route?.query?.tab) ? this.$route.query.tab : 'general',
            tabs: TABS,
            form: emptyForm(),
            connection: null,
            globalModules: {},
            businessEvents: [],
            isTrackingSetupRunning: false,
            webhookStatus: null,
            formSubmissions: null,
            isWebhookActionRunning: false,
            takenSalesChannelIds: [],
            testResult: null,
            isLoading: false,
            isTesting: false,
            isTestSuccessful: false,
            isSaveSuccessful: false,
            showDeleteModal: false,
            shopDoubleOptIn: false,
            orderCounts: null,
            isImporting: false,
            productCounts: null,
            isSyncingCatalog: false,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(this.form.name || null),
        };
    },

    computed: {
        trackingOn() {
            return this.isModuleOn('siteTracking') || this.isModuleOn('eventTracking');
        },

        webhooksOn() {
            return this.isModuleOn('webhooks');
        },

        webhookSourceOptions() {
            return ['public', 'admin', 'system'].map((value) => ({
                value,
                label: this.$tc(`mvx-active-campaign.connection.detail.webhooks.source.${value}`),
            }));
        },

        webhookBounceOptions() {
            return ['record', 'unsubscribe'].map((value) => ({
                value,
                label: this.$tc(`mvx-active-campaign.connection.detail.webhooks.bounce.${value}`),
            }));
        },

        formSubmissionCounts() {
            const counts = this.formSubmissions?.counts || {};

            return Object.keys(counts)
                .filter((status) => counts[status] > 0)
                .map((status) => `${this.$tc(`mvx-active-campaign.connection.detail.forms.status.${status}`)}: ${counts[status]}`)
                .join(', ');
        },

        webhookEventCounts() {
            const counts = this.webhookStatus?.events24h || {};

            return Object.keys(counts).map((status) => `${this.$tc(`mvx-active-campaign.connection.detail.webhooks.status.${status}`)}: ${counts[status]}`).join(', ');
        },

        trackingSetup() {
            const setup = this.connection?.trackingSetup;

            return setup && typeof setup === 'object' ? setup : null;
        },

        trackingHints() {
            const hints = [];
            if (this.isModuleOn('eventTracking') && !this.form.trackingAccountId) {
                hints.push('missingAccountId');
            }
            if (this.isModuleOn('eventTracking') && !this.form.eventKey && !this.connection?.eventKeyHint) {
                hints.push('missingEventKey');
            }
            if ((this.trackingSetup?.domains || []).some((domain) => domain.status === 'forbidden')) {
                hints.push('domainsForbidden');
            }

            return hints;
        },

        connectionRepository() {
            return this.repositoryFactory.create('activecampaign_connection');
        },

        salesChannelRepository() {
            return this.repositoryFactory.create('sales_channel');
        },

        categoryRepository() {
            return this.repositoryFactory.create('category');
        },

        isCreate() {
            return !this.connectionId;
        },

        canEdit() {
            return this.acl.can(this.isCreate ? 'activecampaign.creator' : 'activecampaign.editor');
        },

        salesChannelCriteria() {
            const criteria = new Criteria(1, 25);
            if (this.takenSalesChannelIds.length > 0) {
                criteria.addFilter(Criteria.not('AND', [Criteria.equalsAny('id', this.takenSalesChannelIds)]));
            }

            return criteria;
        },

        keyPlaceholder() {
            return this.connection?.apiKeyHint
                ? this.$tc('mvx-active-campaign.connection.detail.keepKeyPlaceholder', 0, { hint: this.connection.apiKeyHint })
                : '';
        },

        eventKeyPlaceholder() {
            return this.connection?.eventKeyHint
                ? this.$tc('mvx-active-campaign.connection.detail.keepKeyPlaceholder', 0, { hint: this.connection.eventKeyHint })
                : '';
        },

        features() {
            return this.testResult?.features || this.connection?.features || {};
        },

        modules() {
            return Object.keys(this.globalModules).map((name) => {
                const feature = MODULE_FEATURES[name];

                return {
                    name,
                    globallyEnabled: this.globalModules[name],
                    unavailable: feature ? this.features[feature] === 'unavailable' : false,
                };
            });
        },

        eventGroups() {
            const groups = {};
            this.businessEvents.forEach((event) => {
                groups[event.group] = [...(groups[event.group] || []), event];
            });

            return Object.keys(groups).map((name) => ({ name, events: groups[name] }));
        },

        doubleOptInOptions() {
            // 'activecampaign' is reserved: double opt-in sent by ActiveCampaign is not available yet
            return ['shopware', 'none'].map((value) => ({
                value,
                label: this.$tc(`mvx-active-campaign.connection.detail.doubleOptIn.${value}`),
            }));
        },

        contactDeleteOptions() {
            return ['delete', 'anonymize', 'keep'].map((value) => ({
                value,
                label: this.$tc(`mvx-active-campaign.connection.detail.contactDelete.${value}`),
            }));
        },

        cancelledModeOptions() {
            return ['zero', 'delete'].map((value) => ({
                value,
                label: this.$tc(`mvx-active-campaign.connection.detail.ecom.cancelledMode.${value}`),
            }));
        },

        cartConsentOptions() {
            return ['newsletter', 'all'].map((value) => ({
                value,
                label: this.$tc(`mvx-active-campaign.connection.detail.ecom.cartConsent.${value}`),
            }));
        },

        isCatalogOn() {
            return this.isModuleOn('productCatalog');
        },

        catalogChannelCriteria() {
            const criteria = new Criteria(1, 25);
            criteria.addFilter(Criteria.equalsAny('id', this.form.salesChannelIds.length > 0 ? this.form.salesChannelIds : ['none']));

            return criteria;
        },

        catalogChanged() {
            return !!this.connection?.catalogSettingsChangedAt;
        },

        isEcomOn() {
            return this.isModuleOn('deepData') || this.isModuleOn('abandonedCart');
        },

        deepDataUnavailable() {
            return this.features.deepData === 'unavailable';
        },

        deepDataMissing() {
            return !this.isCreate && this.isEcomOn && !this.deepDataUnavailable && !this.connection?.deepDataConnectionId;
        },

        deepDataSince() {
            const since = this.connection?.deepDataSince;

            return since ? Shopware.Utils.format.date(since) : null;
        },

        showDoubleOptInWarning() {
            return this.form.doubleOptInMode === 'none' && this.shopDoubleOptIn;
        },

        statusLabel() {
            return this.connection ? this.$tc(`mvx-active-campaign.connection.status.${this.connection.status}`) : '';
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
        isTab(tab) {
            return this.isCreate || this.activeTab === tab;
        },

        // sw-tabs emits the tab item component (6.6 and 6.7), not its name
        onTabChange(item) {
            const name = typeof item === 'string' ? item : item && item.name;
            if (TABS.includes(name)) {
                this.activeTab = name;
            }
        },

        load() {
            this.isLoading = true;
            this.testResult = null;

            return Promise.all([
                this.loadConnection(),
                this.loadTakenSalesChannels(),
                this.loadGlobalModules(),
                this.loadShopDoubleOptIn(),
                this.loadOrderCounts(),
                this.loadProductCounts(),
            ])
                .finally(() => {
                    this.isLoading = false;
                });
        },

        loadConnection() {
            if (this.isCreate) {
                this.connection = null;
                this.form = emptyForm();

                return Promise.resolve();
            }

            const criteria = new Criteria(1, 1);
            criteria.addAssociation('salesChannels');

            return this.connectionRepository.get(this.connectionId, Shopware.Context.api, criteria).then((connection) => {
                this.connection = connection;
                this.form = {
                    ...emptyForm(),
                    id: connection.id,
                    name: connection.name,
                    active: connection.active,
                    apiUrl: connection.apiUrl,
                    trackingAccountId: connection.trackingAccountId || '',
                    salesChannelIds: (connection.salesChannels || []).map((salesChannel) => salesChannel.id),
                    defaultListId: connection.defaultListId || '',
                    defaultTags: Array.isArray(connection.defaultTags) ? connection.defaultTags : Object.values(connection.defaultTags || {}),
                    doubleOptInMode: connection.doubleOptInMode === 'none' ? 'none' : 'shopware',
                    moduleToggles: { ...(connection.moduleToggles || {}) },
                    eventToggles: { ...(connection.eventToggles || {}) },
                    logoUrl: connection.logoUrl || '',
                    syncGuests: !!connection.syncGuests,
                    contactNote: connection.contactNote !== false,
                    contactDeleteMode: connection.contactDeleteMode || 'delete',
                    personalData: {
                        names: !connection.personalData || connection.personalData.names !== false,
                        phone: !connection.personalData || connection.personalData.phone !== false,
                        identifyVisitors: !connection.personalData || connection.personalData.identifyVisitors !== false,
                    },
                    ecomCancelledMode: connection.ecomCancelledMode || 'zero',
                    ecomImportMonths: connection.ecomImportMonths ?? 24,
                    abandonedCartDelayMinutes: connection.abandonedCartDelayMinutes ?? 60,
                    abandonedCartMaxAgeDays: connection.abandonedCartMaxAgeDays ?? 7,
                    abandonedCartLinkDays: connection.abandonedCartLinkDays ?? 30,
                    abandonedCartConsent: connection.abandonedCartConsent || 'newsletter',
                    catalogSalesChannelId: connection.catalogSalesChannelId || null,
                    catalogCategoryIds: Array.isArray(connection.catalogCategoryIds) ? connection.catalogCategoryIds : [],
                    catalogOnlyAvailable: !!connection.catalogOnlyAvailable,
                    customTrackingEvents: Array.isArray(connection.customTrackingEvents) ? connection.customTrackingEvents : [],
                    webhookSubscribeSources: Array.isArray(connection.webhookSubscribeSources) ? connection.webhookSubscribeSources : ['public'],
                    webhookBounceAction: connection.webhookBounceAction || 'record',
                    contactFormSync: !!connection.contactFormSync,
                    contactFormTag: connection.contactFormTag || '',
                    crmSettings: { ...emptyCrmSettings(), ...(connection.crmSettings || {}) },
                    customObjectSettings: connection.customObjectSettings && !Array.isArray(connection.customObjectSettings) ? { ...connection.customObjectSettings } : {},
                };
                this.loadFormSubmissions();

                return this.loadWebhookStatus();
            });
        },

        loadFormSubmissions() {
            if (this.isCreate) {
                return;
            }
            this.mvxActiveCampaignFormService
                .submissions(this.connectionId)
                .then((result) => {
                    this.formSubmissions = result;
                })
                .catch(() => {
                    this.formSubmissions = null;
                });
        },

        loadWebhookStatus() {
            if (this.isCreate) {
                this.webhookStatus = null;

                return Promise.resolve();
            }

            return this.mvxActiveCampaignConnectionService
                .webhookStatus(this.connectionId)
                .then((status) => {
                    this.webhookStatus = status;
                })
                .catch(() => {
                    this.webhookStatus = null;
                });
        },

        onWebhookAction(action) {
            this.isWebhookActionRunning = true;

            return this.mvxActiveCampaignConnectionService
                .webhookAction(this.connectionId, action)
                .then((status) => {
                    this.webhookStatus = status;
                    this.createNotificationSuccess({ message: this.$tc(`mvx-active-campaign.connection.detail.webhooks.done.${action}`) });
                })
                .catch((error) => {
                    this.createNotificationError({ message: this.errorMessage(error) });
                })
                .finally(() => {
                    this.isWebhookActionRunning = false;
                });
        },

        loadTakenSalesChannels() {
            const criteria = new Criteria(1, 500);
            criteria.addAssociation('salesChannels');
            if (this.connectionId) {
                criteria.addFilter(Criteria.not('AND', [Criteria.equals('id', this.connectionId)]));
            }

            return this.connectionRepository.search(criteria, Shopware.Context.api).then((result) => {
                this.takenSalesChannelIds = result.flatMap((connection) => (connection.salesChannels || []).map((salesChannel) => salesChannel.id));
            });
        },

        loadGlobalModules() {
            return this.mvxActiveCampaignStatusService
                .getStatus()
                .then((status) => {
                    this.globalModules = status.modules;
                    this.businessEvents = status.businessEvents || [];
                })
                .catch(() => {
                    this.globalModules = {};
                    this.businessEvents = [];
                });
        },

        loadShopDoubleOptIn() {
            return this.systemConfigApiService
                .getValues('core.newsletter')
                .then((values) => {
                    this.shopDoubleOptIn = !!values['core.newsletter.doubleOptIn'] || !!values['core.newsletter.doubleOptInRegistered'];
                })
                .catch(() => {
                    this.shopDoubleOptIn = false;
                });
        },

        loadOrderCounts() {
            if (this.isCreate) {
                this.orderCounts = null;

                return Promise.resolve();
            }

            return this.mvxActiveCampaignSyncReportService
                .getReport(this.connectionId, { remoteType: 'ecom_order', limit: 1 })
                .then((report) => {
                    this.orderCounts = report.counts || {};
                })
                .catch(() => {
                    this.orderCounts = null;
                });
        },

        loadProductCounts() {
            if (this.isCreate) {
                this.productCounts = null;

                return Promise.resolve();
            }

            return this.mvxActiveCampaignSyncReportService
                .getReport(this.connectionId, { remoteType: 'product', limit: 1 })
                .then((report) => {
                    this.productCounts = report.counts || {};
                })
                .catch(() => {
                    this.productCounts = null;
                });
        },

        onSyncCatalog() {
            this.isSyncingCatalog = true;

            return this.mvxActiveCampaignReindexService
                .reindex(['product'], this.connectionId)
                .then(() => {
                    this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.connection.detail.catalog.syncStarted') });
                    if (this.connection) {
                        this.connection.catalogSettingsChangedAt = null;
                    }
                })
                .catch((error) => {
                    this.createNotificationError({ message: this.errorMessage(error) });
                })
                .finally(() => {
                    this.isSyncingCatalog = false;
                });
        },

        onImportOrders() {
            this.isImporting = true;

            return this.mvxActiveCampaignReindexService
                .reindex(['order'])
                .then(() => {
                    this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.connection.detail.ecom.importStarted') });
                })
                .catch((error) => {
                    this.createNotificationError({ message: this.errorMessage(error) });
                })
                .finally(() => {
                    this.isImporting = false;
                });
        },

        onRunTrackingSetup() {
            this.isTrackingSetupRunning = true;

            return this.mvxActiveCampaignConnectionService
                .runTrackingSetup(this.connectionId)
                .then(() => {
                    this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.connection.detail.tracking.setupQueued') });
                })
                .catch((error) => {
                    this.createNotificationError({ message: this.errorMessage(error) });
                })
                .finally(() => {
                    this.isTrackingSetupRunning = false;
                });
        },

        isModuleOn(name) {
            const value = this.form.moduleToggles[name];

            return typeof value === 'boolean' ? value : ENABLED_BY_DEFAULT.includes(name);
        },

        setModule(name, value) {
            this.form.moduleToggles = { ...this.form.moduleToggles, [name]: value };
        },

        isEventOn(event) {
            const value = this.form.eventToggles[event.name];

            return typeof value === 'boolean' ? value : event.enabledByDefault;
        },

        setEvent(name, value) {
            this.form.eventToggles = { ...this.form.eventToggles, [name]: value };
        },

        moduleLabel(name) {
            return this.$tc(`mvx-active-campaign.modules.${name}`);
        },

        featureLabel(name) {
            return this.$tc(`mvx-active-campaign.connection.detail.feature.${name}`);
        },

        featureVariant(availability) {
            return { available: 'success', unavailable: 'danger' }[availability] || 'neutral';
        },

        payload() {
            const nullable = (value) => (value === '' ? null : value);

            return {
                ...this.form,
                apiKey: nullable(this.form.apiKey),
                eventKey: nullable(this.form.eventKey),
                trackingAccountId: nullable(this.form.trackingAccountId),
                catalogSalesChannelId: this.form.salesChannelIds.includes(this.form.catalogSalesChannelId) ? this.form.catalogSalesChannelId : null,
                defaultListId: nullable(this.form.defaultListId),
                logoUrl: nullable(this.form.logoUrl),
            };
        },

        errorMessage(error) {
            const apiError = error?.response?.data?.errors?.[0];
            if (!apiError) {
                return this.$tc('mvx-active-campaign.connection.error.generic');
            }

            const key = `mvx-active-campaign.connection.error.${apiError.code}`;
            const message = this.$tc(key, 0, apiError.meta?.parameters || {});

            return message === key ? apiError.detail : message;
        },

        onTest() {
            this.isTesting = true;
            this.isTestSuccessful = false;

            return this.mvxActiveCampaignConnectionService
                .test({ id: this.form.id, apiUrl: this.form.apiUrl || null, apiKey: this.form.apiKey || null })
                .then((result) => {
                    this.testResult = result;
                    if (result.successful) {
                        this.isTestSuccessful = true;
                        this.createNotificationSuccess({
                            message: this.$tc('mvx-active-campaign.connection.detail.testSuccess', 0, { account: result.accountName || '' }),
                        });

                        return;
                    }

                    const key = `mvx-active-campaign.connection.detail.testError.${result.errorCode}`;
                    const message = this.$tc(key);
                    this.createNotificationError({ message: message === key ? result.errorMessage : message });
                })
                .catch((error) => {
                    this.createNotificationError({ message: this.errorMessage(error) });
                })
                .finally(() => {
                    this.isTesting = false;
                });
        },

        onSave() {
            this.isLoading = true;
            this.isSaveSuccessful = false;

            return this.mvxActiveCampaignConnectionService
                .save(this.payload())
                .then((result) => {
                    this.isSaveSuccessful = true;
                    (result.warnings || []).forEach((warning) => {
                        this.createNotificationWarning({ message: this.warningMessage(warning) });
                    });

                    if (this.isCreate) {
                        this.$router.push({ name: 'mvx.active.campaign.connectionDetail', params: { id: result.id } });

                        return null;
                    }

                    return this.load();
                })
                .catch((error) => {
                    this.createNotificationError({ message: this.errorMessage(error) });
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        warningMessage(warning) {
            const key = `mvx-active-campaign.connection.warning.${warning.code}`;
            const message = this.$tc(key);

            return message === key ? warning.message : message;
        },

        onDeleted() {
            this.showDeleteModal = false;
            this.$router.push({ name: 'mvx.active.campaign.connectionList' });
        },
    },
});
