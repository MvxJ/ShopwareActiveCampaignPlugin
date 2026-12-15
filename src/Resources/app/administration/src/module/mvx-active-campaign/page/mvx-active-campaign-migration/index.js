import template from './mvx-active-campaign-migration.html.twig';
import './mvx-active-campaign-migration.scss';
import {
    ITEM_OUTCOMES,
    KINDS,
    MODES,
    canStartDryRun,
    defaultSelection,
    dryRunBody,
    exportName,
    isRunning,
    needsLegacyConnection,
    outcomeVariant,
    reportRows,
    stepOf,
    tiles,
    warnings,
} from '../../migration';

const POLL_MS = 3000;

/**
 * Migration from another integration: detect what it left in ActiveCampaign, choose the DeepData
 * connection, the mode and the fields, run a dry run, review and export the report, then apply it
 * (confirmation) and follow the progress.
 */
Shopware.Component.register('mvx-active-campaign-migration', {
    template,

    inject: ['acl', 'mvxActiveCampaignMigrationService'],

    mixins: [Shopware.Mixin.getByName('notification')],

    props: {
        connectionId: {
            type: String,
            required: true,
        },
    },

    data() {
        return {
            detected: null,
            selection: defaultSelection(null),
            run: null,
            items: [],
            total: 0,
            page: 1,
            limit: 25,
            filter: { kind: null, outcome: null },
            showApply: false,
            isLoading: false,
            isWorking: false,
            pollTimer: null,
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

        step() {
            return stepOf(this.run);
        },

        running() {
            return isRunning(this.run);
        },

        modeOptions() {
            return MODES.map((value) => ({ value, label: this.$tc(`mvx-active-campaign.migration.mode.${value}`) }));
        },

        kindOptions() {
            return KINDS.map((value) => ({ value, label: this.$tc(`mvx-active-campaign.migration.kind.${value}`) }));
        },

        outcomeOptions() {
            return ITEM_OUTCOMES.map((value) => ({ value, label: this.$tc(`mvx-active-campaign.migration.outcome.${value}`) }));
        },

        connectionOptions() {
            return (this.detected?.connections || []).map((connection) => ({
                value: connection.id,
                label: `${connection.label}: ${connection.name} (#${connection.id})`,
            }));
        },

        needsLegacy() {
            return needsLegacyConnection(this.selection.mode);
        },

        canDryRun() {
            return this.canEdit && !this.running && canStartDryRun(this.selection);
        },

        tiles() {
            return tiles(this.run);
        },

        reportRows() {
            return reportRows(this.run?.report);
        },

        detectionWarnings() {
            return warnings(this.detected || this.run?.detected);
        },

        pages() {
            return Math.max(1, Math.ceil(this.total / this.limit));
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

    beforeUnmount() {
        this.stopPolling();
    },

    methods: {
        outcomeVariant,

        load() {
            this.isLoading = true;

            return this.mvxActiveCampaignMigrationService.runs(this.connectionId)
                .then((response) => this.setRun((response.runs || [])[0] || null))
                .catch((error) => this.notifyError(error))
                .finally(() => {
                    this.isLoading = false;
                });
        },

        setRun(run) {
            this.run = run;
            this.stopPolling();
            if (!run) {
                return Promise.resolve();
            }
            if (isRunning(run)) {
                this.pollTimer = setTimeout(() => this.refresh(), POLL_MS);
            }

            return ['review', 'done'].includes(stepOf(run)) ? this.loadItems() : Promise.resolve();
        },

        refresh() {
            if (!this.run) {
                return Promise.resolve();
            }

            return this.mvxActiveCampaignMigrationService.run(this.connectionId, this.run.id)
                .then((response) => this.setRun(response.run))
                .catch((error) => this.notifyError(error));
        },

        stopPolling() {
            if (this.pollTimer) {
                clearTimeout(this.pollTimer);
                this.pollTimer = null;
            }
        },

        onDetect() {
            this.isWorking = true;

            return this.mvxActiveCampaignMigrationService.detect(this.connectionId)
                .then((response) => {
                    this.detected = response.detected;
                    this.selection = defaultSelection(response.detected);
                })
                .catch((error) => this.notifyError(error))
                .finally(() => {
                    this.isWorking = false;
                });
        },

        toggleField(id, checked) {
            const fields = this.selection.fields.filter((field) => field !== id);
            this.selection = { ...this.selection, fields: checked ? [...fields, id] : fields };
        },

        onDryRun() {
            this.isWorking = true;

            return this.mvxActiveCampaignMigrationService.dryRun(this.connectionId, dryRunBody(this.selection))
                .then((response) => this.setRun(response.run))
                .catch((error) => this.notifyError(error))
                .finally(() => {
                    this.isWorking = false;
                });
        },

        onApply() {
            this.isWorking = true;

            return this.mvxActiveCampaignMigrationService.apply(this.connectionId, this.run.id, this.selection.startSync !== false)
                .then((response) => {
                    this.showApply = false;
                    this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.migration.applyStarted') });

                    return this.setRun(response.run);
                })
                .catch((error) => this.notifyError(error))
                .finally(() => {
                    this.isWorking = false;
                });
        },

        onResume() {
            return this.mvxActiveCampaignMigrationService.resume(this.connectionId, this.run.id)
                .then((response) => this.setRun(response.run))
                .catch((error) => this.notifyError(error));
        },

        onNewMigration() {
            this.stopPolling();
            this.run = null;
            this.items = [];

            return this.onDetect();
        },

        loadItems() {
            const params = { page: this.page, limit: this.limit };
            Object.keys(this.filter).forEach((key) => {
                if (this.filter[key]) {
                    params[key] = this.filter[key];
                }
            });

            return this.mvxActiveCampaignMigrationService.items(this.connectionId, this.run.id, params)
                .then((response) => {
                    this.items = response.items || [];
                    this.total = response.total || 0;
                })
                .catch((error) => this.notifyError(error));
        },

        onFilter(key, value) {
            this.filter = { ...this.filter, [key]: value || null };
            this.page = 1;

            return this.loadItems();
        },

        onPage(page) {
            this.page = Math.min(Math.max(1, page), this.pages);

            return this.loadItems();
        },

        onExport(format) {
            return this.mvxActiveCampaignMigrationService.download(this.connectionId, this.run.id, format)
                .then((data) => {
                    const link = document.createElement('a');
                    link.href = URL.createObjectURL(data instanceof Blob ? data : new Blob([data]));
                    link.download = exportName(this.run, format);
                    link.click();
                    URL.revokeObjectURL(link.href);
                })
                .catch((error) => this.notifyError(error));
        },

        reason(item) {
            const reason = item.detail?.reason;

            return reason ? this.$tc(`mvx-active-campaign.migration.reason.${reason}`) : '';
        },

        notifyError(error) {
            const errors = error?.response?.data?.errors || [];
            this.createNotificationError({
                message: errors.map((item) => item.detail).filter(Boolean).join(' ') || this.$tc('mvx-active-campaign.migration.actionFailed'),
            });
        },
    },
});
