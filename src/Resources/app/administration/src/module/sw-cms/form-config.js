/**
 * Shared helpers of the ActiveCampaign CMS elements (default config, field targets).
 */
export const CATEGORY = 'mvx-active-campaign';

export const STANDARD_TARGETS = ['email', 'firstName', 'lastName', 'phone'];

export function fieldRow(target, required = false) {
    return { target, label: '', placeholder: '', required: target === 'email' || required, width: 'full' };
}

/**
 * Field rows of a new element. The default config holds no rows: the CMS editor merges the default
 * config into stored configs, which would append default rows to stored lists.
 */
export const DEFAULT_ROWS = {
    'mvx-ac-form': ['email', 'firstName', 'lastName'],
    'mvx-ac-newsletter': ['email', 'firstName'],
};

export function nativeDefaultConfig() {
    return {
        connectionId: { source: 'static', value: null },
        fields: { source: 'static', value: [] },
        listId: { source: 'static', value: null },
        tags: { source: 'static', value: [] },
        automationId: { source: 'static', value: null },
        couponCampaignId: { source: 'static', value: null },
        consent: { source: 'static', value: true },
        consentText: { source: 'static', value: '' },
        channelConsent: { source: 'static', value: 'off' },
        smsConsentText: { source: 'static', value: '' },
        whatsappConsentText: { source: 'static', value: '' },
        title: { source: 'static', value: '' },
        buttonText: { source: 'static', value: '' },
        successMessage: { source: 'static', value: '' },
        visibility: { source: 'static', value: 'all' },
    };
}

export function embedDefaultConfig() {
    return {
        connectionId: { source: 'static', value: null },
        formId: { source: 'static', value: null },
        formName: { source: 'static', value: '' },
        formType: { source: 'static', value: 'inline' },
        embedHost: { source: 'static', value: '' },
        visibility: { source: 'static', value: 'all' },
    };
}

/**
 * E-mail is always the first row and required.
 *
 * @param {Array} rows
 * @returns {Array}
 */
export function normalizeRows(rows, elementType = null) {
    if ((!Array.isArray(rows) || rows.length === 0) && DEFAULT_ROWS[elementType]) {
        return DEFAULT_ROWS[elementType].map((target) => fieldRow(target));
    }
    const list = Array.isArray(rows) ? rows.filter((row) => row && typeof row.target === 'string') : [];
    const email = list.find((row) => row.target === 'email') || fieldRow('email');
    const others = list.filter((row) => row.target !== 'email');

    return [{ ...email, required: true }, ...others];
}

