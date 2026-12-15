// The plugin's Flow Builder actions (names as in Flow\FlowActionType) and how the administration shows them.
export const PREFIX = 'action.mvx_active_campaign.';
export const GROUP = 'mvxActiveCampaign';
export const MODAL = 'mvx-ac-flow-action-modal';

export const ACTIONS = {
    add_tag: { icon: 'regular-tag' },
    remove_tag: { icon: 'regular-tag' },
    subscribe_list: { icon: 'regular-envelope' },
    unsubscribe_list: { icon: 'regular-envelope' },
    add_automation: { icon: 'regular-rocket' },
    remove_automation: { icon: 'regular-rocket' },
    track_event: { icon: 'regular-megaphone' },
    update_field: { icon: 'regular-pencil-s' },
    create_deal: { icon: 'regular-shopping-bag' },
    add_note: { icon: 'regular-file-text' },
    create_task: { icon: 'regular-clock' },
    issue_coupon: { icon: 'regular-tag' },
};

// CRM actions work on the deal of the flow's order and need the crm module of the connection
export const CRM_ACTIONS = ['create_deal', 'add_note', 'create_task'];
export const MAX_NOTE_LENGTH = 5000;

export const STANDARD_FIELDS = ['firstName', 'lastName', 'phone'];
export const EVENT_NAME_PATTERN = /^[a-z0-9_]{1,32}$/;
export const MAX_TAGS = 20;

export function typeOf(actionName) {
    if (typeof actionName !== 'string' || !actionName.startsWith(PREFIX)) {
        return null;
    }
    const type = actionName.slice(PREFIX.length);

    return Object.prototype.hasOwnProperty.call(ACTIONS, type) ? type : null;
}

export function isConnectionBound(type) {
    return !['add_tag', 'remove_tag', 'track_event', 'add_note'].includes(type);
}

export function isCrm(type) {
    return CRM_ACTIONS.includes(type);
}

export function needsConsent(type) {
    return type === 'subscribe_list' || type === 'track_event';
}

/**
 * Key the core flow builder service derives from an action name for icons and labels
 * ("action.a_b.c_d" -> "a_bC_d").
 */
export function titleKey(actionName) {
    const parts = actionName.split('.');

    return parts[1] + parts.slice(2).map((part) => part.charAt(0).toUpperCase() + part.slice(1)).join('');
}

export function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

/**
 * Problems of an action config (same rules as Flow\Config\FlowActionConfig), keyed by config key.
 */
export function validateConfig(type, config) {
    const errors = {};
    if (isConnectionBound(type) && !config.connectionId) {
        errors.connectionId = 'required';
    }
    switch (type) {
    case 'add_tag':
    case 'remove_tag': {
        const tags = Array.isArray(config.tags) ? config.tags : [];
        if (tags.length === 0) {
            errors.tags = 'required';
        } else if (tags.length > MAX_TAGS) {
            errors.tags = 'tooMany';
        } else if (tags.some((tag) => typeof tag !== 'string' || tag.trim() !== tag || tag === '' || tag.includes(',') || tag.length > 200)) {
            errors.tags = 'invalidTag';
        }
        break;
    }
    case 'subscribe_list':
    case 'unsubscribe_list':
        if (!config.listId) {
            errors.listId = 'required';
        }
        break;
    case 'add_automation':
    case 'remove_automation':
        if (!config.automationId) {
            errors.automationId = 'required';
        }
        break;
    case 'track_event':
        if (!EVENT_NAME_PATTERN.test(config.eventName || '')) {
            errors.eventName = 'invalidEventName';
        }
        break;
    case 'update_field':
        if (!config.field) {
            errors.field = 'required';
        }
        if (String(config.value ?? '').length > 1000) {
            errors.value = 'tooLong';
        }
        break;
    case 'add_note': {
        const text = String(config.text ?? '').trim();
        if (text === '') {
            errors.text = 'required';
        } else if (text.length > MAX_NOTE_LENGTH) {
            errors.text = 'noteTooLong';
        }
        break;
    }
    case 'issue_coupon':
        if (!config.campaignId) {
            errors.campaignId = 'required';
        }
        break;
    case 'create_task': {
        if (String(config.title ?? '').trim() === '') {
            errors.title = 'required';
        }
        const dueDays = config.dueDays ?? 2;
        if (!Number.isInteger(dueDays) || dueDays < 0 || dueDays > 365) {
            errors.dueDays = 'invalidDueDays';
        }
        break;
    }
    default:
        break;
    }

    return errors;
}
