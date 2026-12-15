import template from './mvx-ac-flow-action-modal.html.twig';
import './mvx-ac-flow-action-modal.scss';
import { STANDARD_FIELDS, typeOf, isConnectionBound, isCrm, needsConsent, validateConfig } from '../../actions';

/**
 * Config modal of every ActiveCampaign flow action. Lists, automations and fields come from the
 * plugin's cache of the chosen connection (refresh button); tag and event names are free text.
 * Emits process-finish with the sequence and its config, like the core modals.
 */
Shopware.Component.register('mvx-ac-flow-action-modal', {
    template,

    inject: ['mvxActiveCampaignFlowService'],

    emits: ['process-finish', 'modal-close'],

    props: {
        sequence: {
            type: Object,
            required: true,
        },
        action: {
            type: String,
            required: false,
            default: null,
        },
    },

    data() {
        return {
            config: {},
            errors: {},
            connections: [],
            options: null,
            isLoading: false,
            loadError: false,
        };
    },

    computed: {
        type() {
            return typeOf(this.action || this.sequence.actionName);
        },

        title() {
            return this.$tc(`mvx-active-campaign.flow.actions.${this.type}`);
        },

        connectionBound() {
            return isConnectionBound(this.type);
        },

        consentOption() {
            return needsConsent(this.type);
        },

        isTag() {
            return this.type === 'add_tag' || this.type === 'remove_tag';
        },

        isCoupon() {
            return this.type === 'issue_coupon';
        },

        couponCampaignOptions() {
            return (this.options?.couponCampaigns || [])
                .filter((campaign) => campaign.active || campaign.id === this.config.campaignId)
                .map((campaign) => ({ value: campaign.id, label: `${campaign.name} (${campaign.key})` }));
        },

        isList() {
            return this.type === 'subscribe_list' || this.type === 'unsubscribe_list';
        },

        isAutomation() {
            return this.type === 'add_automation' || this.type === 'remove_automation';
        },

        isCrm() {
            return isCrm(this.type);
        },

        pipelineOptions() {
            return (this.options?.pipelines || []).map((item) => ({ value: String(item.id), label: item.name }));
        },

        stageOptions() {
            return (this.options?.stages || [])
                .filter((item) => !this.config.pipelineId || item.parentId === this.config.pipelineId)
                .map((item) => ({ value: String(item.id), label: item.name }));
        },

        userOptions() {
            return (this.options?.users || []).map((item) => ({ value: String(item.id), label: item.name }));
        },

        taskTypeOptions() {
            return (this.options?.taskTypes || []).map((item) => ({ value: String(item.id), label: item.name }));
        },

        connectionOptions() {
            return this.connections.map((connection) => ({ value: connection.id, label: connection.name }));
        },

        listOptions() {
            return (this.options?.lists || []).map((list) => ({ value: String(list.id), label: `${list.name} (${list.id})` }));
        },

        automationOptions() {
            return (this.options?.automations || []).map((automation) => ({
                value: String(automation.id),
                label: automation.status === '2'
                    ? `${automation.name} (${this.$tc('mvx-active-campaign.flow.modal.inactive')})`
                    : automation.name,
            }));
        },

        fieldOptions() {
            return (this.options?.fields || []).map((field) => ({
                value: field.value,
                label: STANDARD_FIELDS.includes(field.value) ? this.$tc(`mvx-active-campaign.flow.modal.standardField.${field.value}`) : field.label,
            }));
        },

        selectedField() {
            return (this.options?.fields || []).find((field) => field.value === this.config.field) || null;
        },

        valueOptions() {
            return (this.selectedField?.options || []).map((option) => ({ value: option.value, label: option.label }));
        },

        cacheEmpty() {
            if (!this.options) {
                return false;
            }
            if (this.isList) {
                return this.options.lists.length === 0;
            }

            return this.isAutomation && this.options.automations.length === 0;
        },

        connectionMissing() {
            return Boolean(this.config.connectionId) && !this.connections.some((connection) => connection.id === this.config.connectionId);
        },
    },

    created() {
        this.config = this.defaults();
        if (this.connectionBound) {
            this.loadConnections();
        }
    },

    methods: {
        defaults() {
            const stored = this.sequence?.config ? { ...this.sequence.config } : {};
            const config = { ...stored };
            if (this.isTag) {
                config.tags = Array.isArray(stored.tags) ? [...stored.tags] : [];
            }
            if (this.consentOption) {
                config.otherLegalBasis = stored.otherLegalBasis === true;
            }
            if (this.type === 'create_task') {
                config.dueDays = Number.isInteger(stored.dueDays) ? stored.dueDays : 2;
            }

            return config;
        },

        loadConnections() {
            this.isLoading = true;

            return this.mvxActiveCampaignFlowService.connections()
                .then(({ connections }) => {
                    // CRM actions only offer connections with the crm module
                    this.connections = this.isCrm ? connections.filter((connection) => connection.crm) : connections;
                    if (!this.config.connectionId && connections.length === 1) {
                        this.config.connectionId = connections[0].id;
                    }

                    return this.loadOptions();
                })
                .catch(() => {
                    this.loadError = true;
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        loadOptions(refresh = false) {
            this.options = null;
            this.loadError = false;
            if (!this.config.connectionId) {
                return Promise.resolve();
            }
            this.isLoading = true;
            const request = refresh
                ? this.mvxActiveCampaignFlowService.refresh(this.config.connectionId)
                : this.mvxActiveCampaignFlowService.options(this.config.connectionId);

            return request
                .then((options) => {
                    this.options = options;
                })
                .catch(() => {
                    this.loadError = true;
                })
                .finally(() => {
                    this.isLoading = false;
                });
        },

        onConnectionChange(connectionId) {
            this.config = { ...this.defaults(), connectionId };
            delete this.config.listId;
            delete this.config.automationId;
            delete this.config.field;
            delete this.config.pipelineId;
            delete this.config.stageId;
            delete this.config.assigneeId;
            delete this.config.taskTypeId;
            delete this.config.campaignId;
            this.loadOptions();
        },

        onListChange(listId) {
            this.config.listId = listId || null;
            this.config.listName = (this.options?.lists || []).find((list) => String(list.id) === listId)?.name || null;
        },

        onAutomationChange(automationId) {
            this.config.automationId = automationId || null;
            this.config.automationName = (this.options?.automations || []).find((automation) => String(automation.id) === automationId)?.name || null;
        },

        onCampaignChange(campaignId) {
            this.config.campaignId = campaignId || null;
            this.config.campaignName = (this.options?.couponCampaigns || []).find((campaign) => campaign.id === campaignId)?.name || null;
        },

        onFieldChange(field) {
            this.config.field = field || null;
            this.config.fieldLabel = this.fieldOptions.find((option) => option.value === field)?.label || null;
            this.config.value = '';
        },

        // keeps the name of a chosen pipeline, stage, user or task type for the description
        onSelect(key, nameKey, items, value) {
            this.config[key] = value || null;
            this.config[nameKey] = (items || []).find((item) => String(item.id) === value)?.name || null;
            if (key === 'pipelineId') {
                this.config.stageId = null;
                this.config.stageName = null;
            }
        },

        errorFor(key) {
            const code = this.errors[key];

            return code ? { detail: this.$tc(`mvx-active-campaign.flow.modal.error.${code}`) } : null;
        },

        onSave() {
            this.errors = validateConfig(this.type, this.config);
            if (Object.keys(this.errors).length > 0) {
                return;
            }

            this.$emit('process-finish', { ...this.sequence, config: { ...this.config } });
        },

        onClose() {
            this.$emit('modal-close');
        },
    },
});
