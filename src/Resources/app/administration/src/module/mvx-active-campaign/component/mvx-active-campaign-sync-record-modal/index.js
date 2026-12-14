import template from './mvx-active-campaign-sync-record-modal.html.twig';
import { isGivenUp, recordRoute } from '../../sync-status';

/**
 * Detail of one sync record: error, attempts, remote references and the payload the record would
 * produce now (sent payloads are not stored), with retry in one click.
 */
Shopware.Component.register('mvx-active-campaign-sync-record-modal', {
    template,

    inject: ['mvxActiveCampaignAdminService', 'acl'],

    emits: ['close', 'changed'],

    mixins: [Shopware.Mixin.getByName('notification')],

    props: {
        syncStateId: {
            type: String,
            required: true,
        },
    },

    data() {
        return {
            record: null,
            isLoading: true,
            busy: null,
        };
    },

    computed: {
        canEdit() {
            return this.acl.can('activecampaign.editor');
        },

        payloadJson() {
            const payload = this.record && this.record.currentPayload ? this.record.currentPayload.payload : null;

            return payload ? JSON.stringify(payload, null, 2) : null;
        },

        refsJson() {
            return this.record ? JSON.stringify(this.record.remoteRefs || {}, null, 2) : '';
        },

        givenUp() {
            return isGivenUp(this.record);
        },

        recordRoute() {
            return this.record ? recordRoute(this.record.entityName, this.record.entityId) : null;
        },
    },

    created() {
        this.load();
    },

    methods: {
        load() {
            this.isLoading = true;

            return this.mvxActiveCampaignAdminService
                .getSyncState(this.syncStateId)
                .then((record) => {
                    this.record = record;
                })
                .catch(() => this.createNotificationError({ message: this.$tc('mvx-active-campaign.dashboard.loadError') }))
                .finally(() => {
                    this.isLoading = false;
                });
        },

        run(action) {
            this.busy = action;
            const call = action === 'retry'
                ? this.mvxActiveCampaignAdminService.retrySyncStates([this.syncStateId])
                : this.mvxActiveCampaignAdminService.resetSyncStates([this.syncStateId]);

            return call
                .then((result) => {
                    const count = action === 'retry' ? result.requeued : result.queued;
                    this.createNotificationSuccess({ message: this.$tc(`mvx-active-campaign.records.${action}Done`, count, { count }) });
                    this.$emit('changed');

                    return this.load();
                })
                .catch(() => this.createNotificationError({ message: this.$tc('mvx-active-campaign.dashboard.actionFailed') }))
                .finally(() => {
                    this.busy = null;
                });
        },

        formatDate(value) {
            return value ? Shopware.Utils.format.date(value) : '–';
        },
    },
});
