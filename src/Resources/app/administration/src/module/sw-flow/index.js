// ActiveCampaign actions in the Flow Builder (6.6 and 6.7): labels, icons, group and descriptions
// through the core flow builder service, one modal for every action through the modal name of
// sw-flow-sequence-action.
import { ACTIONS, GROUP, MODAL, PREFIX, typeOf, titleKey, escapeHtml } from './actions';
import './component/mvx-ac-flow-action-modal';

const flowBuilderService = Shopware.Service('flowBuilderService');

if (flowBuilderService) {
    const icons = {};
    const labels = {};
    const names = {};
    const groups = {};
    const descriptions = {};

    Object.entries(ACTIONS).forEach(([type, definition]) => {
        const actionName = `${PREFIX}${type}`;
        const key = titleKey(actionName);
        icons[key] = definition.icon;
        labels[key] = `mvx-active-campaign.flow.actions.${type}`;
        names[`MVX_ACTIVE_CAMPAIGN_${type.toUpperCase()}`] = actionName;
        groups[actionName] = GROUP;
        descriptions[actionName] = (context) => describe(type, context.sequence.config || {}, context.translator);
    });

    flowBuilderService.addIcons(icons);
    flowBuilderService.addLabels(labels);
    flowBuilderService.addActionNames(names);
    flowBuilderService.addGroups({ MVX_ACTIVE_CAMPAIGN: GROUP });
    flowBuilderService.addActionGroupMapping(groups);
    flowBuilderService.addDescriptionCallbacks(descriptions);
}

function describe(type, config, translator) {
    const t = (key, values) => translator.$tc(`mvx-active-campaign.flow.description.${key}`, 0, values);
    const line = (label, value) => `<p><span>${escapeHtml(t(label))}:</span> <span>${escapeHtml(value)}</span></p>`;
    const consent = () => line('consent', t(config.otherLegalBasis ? 'otherLegalBasis' : 'newsletterConsent'));

    switch (type) {
    case 'add_tag':
    case 'remove_tag':
        return line('tags', (config.tags || []).join(', '));
    case 'subscribe_list':
        return line('list', config.listName || config.listId) + consent();
    case 'unsubscribe_list':
        return line('list', config.listName || config.listId);
    case 'add_automation':
    case 'remove_automation':
        return line('automation', config.automationName || config.automationId);
    case 'track_event':
        return line('event', config.eventName) + (config.eventData ? line('eventData', config.eventData) : '') + consent();
    case 'update_field':
        return line('field', config.fieldLabel || config.field) + line('value', config.value ?? '');
    case 'create_deal':
        return line('pipeline', config.pipelineName || config.pipelineId || t('defaultPipeline'))
            + (config.stageId ? line('stage', config.stageName || config.stageId) : '');
    case 'add_note':
        return line('note', config.text || '');
    case 'issue_coupon':
        return line('couponCampaign', config.campaignName || config.campaignId);
    case 'create_task':
        return line('task', config.title || '') + line('dueDays', config.dueDays ?? 2)
            + (config.assigneeId ? line('assignee', config.assigneeName || config.assigneeId) : '');
    default:
        return '';
    }
}

Shopware.Component.override('sw-flow-sequence-action', {
    computed: {
        modalName() {
            return typeOf(this.selectedAction) ? MODAL : this.$super('modalName');
        },
    },
});
