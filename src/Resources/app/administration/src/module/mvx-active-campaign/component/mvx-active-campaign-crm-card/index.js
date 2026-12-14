import template from './mvx-active-campaign-crm-card.html.twig';

const { Criteria } = Shopware.Data;

const MACHINES = {
    order: 'order.state',
    payment: 'order_transaction.state',
    delivery: 'order_delivery.state',
};

/**
 * CRM card of the connection detail: pipeline (or "Create 'Shopware Orders'"), default stage, the
 * ordered stage rules, deal scope, owner, follow-up task and accounts. Edits the given settings
 * object in place; the page saves it with the connection.
 */
Shopware.Component.register('mvx-active-campaign-crm-card', {
    template,

    inject: ['mvxActiveCampaignCrmService', 'repositoryFactory'],

    mixins: [Shopware.Mixin.getByName('notification')],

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
            metadata: { pipelines: [], stages: [], users: [], taskTypes: [] },
            states: {},
            isLoading: false,
        };
    },

    computed: {
        pipelineOptions() {
            return this.metadata.pipelines.map((item) => ({ value: item.id, label: item.name }));
        },

        stageOptions() {
            return this.metadata.stages
                .filter((item) => !this.settings.pipelineId || item.parentId === this.settings.pipelineId)
                .map((item) => ({ value: item.id, label: item.name }));
        },

        userOptions() {
            return this.metadata.users.map((item) => ({ value: item.id, label: item.name }));
        },

        taskTypeOptions() {
            return this.metadata.taskTypes.map((item) => ({ value: item.id, label: item.name }));
        },

        machineOptions() {
            return Object.keys(MACHINES).map((value) => ({
                value,
                label: this.$tc(`mvx-active-campaign.crm.machine.${value}`),
            }));
        },

        statusOptions() {
            return ['', 'won', 'lost'].map((value) => ({
                value,
                label: this.$tc(`mvx-active-campaign.crm.status.${value || 'keep'}`),
            }));
        },

        scopeOptions() {
            return ['b2b', 'all'].map((value) => ({ value, label: this.$tc(`mvx-active-campaign.crm.scope.${value}`) }));
        },
    },

    created() {
        this.load();
        this.loadStates();
    },

    methods: {
        load() {
            this.isLoading = true;

            return this.mvxActiveCampaignCrmService.metadata(this.connectionId)
                .then((data) => this.apply(data))
                .finally(() => {
                    this.isLoading = false;
                });
        },

        apply(data) {
            this.metadata = {
                pipelines: data.pipelines || [],
                stages: data.stages || [],
                users: data.users || [],
                taskTypes: data.taskTypes || [],
            };
        },

        loadStates() {
            const criteria = new Criteria(1, 100);
            criteria.addAssociation('stateMachine');
            criteria.addFilter(Criteria.equalsAny('stateMachine.technicalName', Object.values(MACHINES)));

            return this.repositoryFactory.create('state_machine_state').search(criteria, Shopware.Context.api).then((result) => {
                const states = {};
                Object.entries(MACHINES).forEach(([machine, technicalName]) => {
                    states[machine] = result
                        .filter((state) => state.stateMachine?.technicalName === technicalName)
                        .map((state) => ({ value: state.technicalName, label: state.translated?.name || state.name || state.technicalName }));
                });
                this.states = states;
            });
        },

        onRefresh() {
            this.isLoading = true;

            return this.mvxActiveCampaignCrmService.refresh(this.connectionId)
                .then((data) => this.apply(data))
                .catch((error) => this.notifyError(error))
                .finally(() => {
                    this.isLoading = false;
                });
        },

        onCreatePipeline() {
            this.isLoading = true;

            return this.mvxActiveCampaignCrmService.createPipeline(this.connectionId)
                .then((data) => {
                    this.apply(data);
                    // the server stored pipeline, default stage and rules; keep the form in step
                    Object.assign(this.settings, {
                        pipelineId: data.settings.pipelineId,
                        defaultStageId: data.settings.defaultStageId,
                        stageRules: data.settings.stageRules,
                    });
                    this.createNotificationSuccess({ message: this.$tc('mvx-active-campaign.crm.pipelineCreated') });
                })
                .catch((error) => this.notifyError(error))
                .finally(() => {
                    this.isLoading = false;
                });
        },

        notifyError(error) {
            const detail = error?.response?.data?.errors?.[0]?.detail;
            this.createNotificationError({ message: detail || this.$tc('mvx-active-campaign.connection.error.generic') });
        },

        set(key, value) {
            this.settings[key] = value === '' ? null : value;
        },

        addRule() {
            this.settings.stageRules = [...(this.settings.stageRules || []), { machine: 'order', state: 'open', stageId: null, status: null }];
        },

        removeRule(index) {
            this.settings.stageRules = this.settings.stageRules.filter((rule, position) => position !== index);
        },

        moveRule(index, delta) {
            const rules = [...this.settings.stageRules];
            const target = index + delta;
            if (target < 0 || target >= rules.length) {
                return;
            }
            [rules[index], rules[target]] = [rules[target], rules[index]];
            this.settings.stageRules = rules;
        },

        setRule(index, key, value) {
            const rules = [...this.settings.stageRules];
            rules[index] = { ...rules[index], [key]: value === '' ? null : value };
            this.settings.stageRules = rules;
        },
    },
});
