import template from './mvx-active-campaign-tags.html.twig';
import './mvx-active-campaign-tags.scss';
import { TAG_RULE_ASSIGNMENT } from '../../rule-awareness';

const { Criteria } = Shopware.Data;

export const EVENT_TAGS = ['registered', 'first-order', 'newsletter'];

/**
 * Tags of a connection: tag rules (Rule Builder rule => tag to add or remove), tag prefix and event
 * tags, the re-check prompt and the ActiveCampaign tags (list, create).
 */
Shopware.Component.register('mvx-active-campaign-tags', {
    template,

    inject: ['repositoryFactory', 'acl', 'mvxActiveCampaignTagService'],

    mixins: [Shopware.Mixin.getByName('notification')],

    props: {
        connectionId: {
            type: String,
            required: true,
        },
    },

    data() {
        return {
            connection: null,
            tagRules: null,
            ruleChecks: {},
            eventTags: {},
            remoteTags: [],
            remoteTotal: 0,
            remotePage: 1,
            remoteSearch: '',
            newTagName: '',
            isLoading: false,
            isWorking: false,
            ruleAwareGroupKey: TAG_RULE_ASSIGNMENT,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(this.connection?.name || null),
        };
    },

    computed: {
        tagRuleRepository() {
            return this.repositoryFactory.create('activecampaign_tag_rule');
        },

        connectionRepository() {
            return this.repositoryFactory.create('activecampaign_connection');
        },

        canEdit() {
            return this.acl.can('mvx_active_campaign_connection.editor');
        },

        prefix() {
            return this.connection?.tagPrefix || '';
        },

        showRecheckPrompt() {
            return !!this.connection?.tagRulesChangedAt;
        },

        actionOptions() {
            return ['add', 'remove'].map((value) => ({
                value,
                label: this.$tc(`mvx-active-campaign.tags.action.${value}`),
            }));
        },

        remotePages() {
            return Math.max(1, Math.ceil((this.remoteTotal || 0) / 25));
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

            return Promise.all([this.loadConnection(), this.loadTagRules()])
                .then(() => this.loadRemoteTags())
                .finally(() => {
                    this.isLoading = false;
                });
        },

        loadConnection() {
            return this.connectionRepository.get(this.connectionId).then((connection) => {
                this.connection = connection;
                const stored = connection?.eventTags || {};
                this.eventTags = Object.fromEntries(EVENT_TAGS.map((key) => [key, {
                    enabled: stored[key]?.enabled !== false,
                    name: stored[key]?.name || key,
                }]));
            });
        },

        loadTagRules() {
            const criteria = new Criteria(1, 500);
            criteria.addFilter(Criteria.equals('connectionId', this.connectionId));
            criteria.addSorting(Criteria.sort('position', 'ASC'));
            criteria.addSorting(Criteria.sort('createdAt', 'ASC'));

            return this.tagRuleRepository.search(criteria).then((result) => {
                this.tagRules = result;

                return this.checkRules();
            });
        },

        loadRemoteTags() {
            return this.mvxActiveCampaignTagService
                .list(this.connectionId, { search: this.remoteSearch, page: this.remotePage })
                .then((result) => {
                    this.remoteTags = result.tags;
                    this.remoteTotal = result.total;
                })
                .catch((error) => this.notifyError(error));
        },

        checkRules() {
            const ruleIds = [...new Set(Array.from(this.tagRules || []).map((tagRule) => tagRule.ruleId).filter(Boolean))];
            if (ruleIds.length === 0) {
                this.ruleChecks = {};

                return Promise.resolve();
            }

            return this.mvxActiveCampaignTagService.ruleCheck(this.connectionId, ruleIds).then((result) => {
                this.ruleChecks = result.rules || {};
            });
        },

        fullName(tagName) {
            return `${this.prefix}${tagName || ''}`;
        },

        incompatible(tagRule) {
            return this.ruleChecks[tagRule.ruleId]?.incompatible || [];
        },

        timeBased(tagRule) {
            return !!this.ruleChecks[tagRule.ruleId]?.timeBased;
        },

        onAddTagRule() {
            const tagRule = this.tagRuleRepository.create();
            tagRule.connectionId = this.connectionId;
            tagRule.action = 'add';
            tagRule.active = true;
            tagRule.tagName = '';
            tagRule.position = this.tagRules.length;
            this.tagRules.add(tagRule);
        },

        onRemoveTagRule(tagRule) {
            if (tagRule.isNew()) {
                this.tagRules.remove(tagRule.id);

                return Promise.resolve();
            }

            return this.run(() => this.tagRuleRepository.delete(tagRule.id)).then(() => this.reload());
        },

        onSave() {
            const eventTags = Object.fromEntries(Object.entries(this.eventTags).map(([key, option]) => [key, {
                enabled: option.enabled,
                name: (option.name || '').trim() || key,
            }]));
            const isDefault = Object.entries(eventTags).every(([key, option]) => option.enabled && option.name === key);
            if (this.connection.eventTags || !isDefault) {
                // untouched defaults stay unset, so saving does not ask for a re-check
                this.connection.eventTags = eventTags;
            }

            return this.run(
                () => this.connectionRepository.save(this.connection)
                    .then(() => this.tagRuleRepository.saveAll(this.tagRules)),
                () => this.$tc('mvx-active-campaign.tags.saved'),
            ).then(() => this.reload());
        },

        onRecheck(dismiss) {
            return this.run(
                () => this.mvxActiveCampaignTagService.recheck(this.connectionId, dismiss),
                () => this.$tc(dismiss ? 'mvx-active-campaign.tags.recheckDismissed' : 'mvx-active-campaign.tags.recheckStarted'),
            ).then(() => this.loadConnection());
        },

        onSearchRemote() {
            this.remotePage = 1;

            return this.loadRemoteTags();
        },

        onRemotePage(delta) {
            this.remotePage = Math.min(this.remotePages, Math.max(1, this.remotePage + delta));

            return this.loadRemoteTags();
        },

        onCreateTag() {
            const name = this.newTagName.trim();
            if (!name) {
                return Promise.resolve();
            }

            return this.run(
                () => this.mvxActiveCampaignTagService.create(this.connectionId, name),
                (result) => this.$tc(result.created ? 'mvx-active-campaign.tags.tagCreated' : 'mvx-active-campaign.tags.tagExists', 0, { name: result.name }),
            ).then(() => {
                this.newTagName = '';

                return this.loadRemoteTags();
            });
        },

        onUseTag(tag) {
            const prefix = this.prefix.toLowerCase();
            const name = prefix && tag.name.toLowerCase().startsWith(prefix) ? tag.name.slice(prefix.length) : tag.name;
            this.onAddTagRule();
            Array.from(this.tagRules).pop().tagName = name;
        },

        reload() {
            return Promise.all([this.loadConnection(), this.loadTagRules()]);
        },

        run(action, successMessage) {
            this.isWorking = true;

            return action()
                .then((result) => {
                    if (successMessage) {
                        this.createNotificationSuccess({ message: successMessage(result) });
                    }

                    return result;
                })
                .catch((error) => this.notifyError(error))
                .finally(() => {
                    this.isWorking = false;
                });
        },

        notifyError(error) {
            const errors = error?.response?.data?.errors || [];
            this.createNotificationError({
                message: errors.map((item) => item.detail).filter(Boolean).join(' ') || this.$tc('mvx-active-campaign.tags.actionFailed'),
            });
        },
    },
});
