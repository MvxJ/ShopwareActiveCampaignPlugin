// Helpers of the coupon campaign page (same rules as Coupon\Campaign\CampaignKey and CampaignInput).
export const KEY_PATTERN = /^[a-z0-9](?:[a-z0-9_-]{0,30}[a-z0-9])?$/;
export const FIELD_PREFIX = 'SW_COUPON_';

export function normalizeKey(value) {
    const key = String(value ?? '')
        .trim()
        .toLowerCase()
        .replace(/[^a-z0-9_-]+/g, '-')
        .replace(/^[-_]+|[-_]+$/g, '');

    return key.length > 0 && key.length <= 32 ? key : '';
}

export function isValidKey(value) {
    return KEY_PATTERN.test(String(value ?? ''));
}

// Personalization tag of a campaign's field, as used in e-mails: %SW_COUPON_WELCOME%
export function perstagOf(key) {
    return `%${FIELD_PREFIX}${String(key ?? '').toUpperCase().replace(/-/g, '_')}%`;
}

export function statusVariant(status) {
    return {
        ok: 'success',
        low: 'warning',
        exhausted: 'danger',
        broken: 'danger',
    }[status] || 'neutral';
}

export function needsAttention(campaign) {
    return Boolean(campaign?.active) && ['exhausted', 'broken'].includes(campaign.status);
}

// Problems of the edit form, keyed by field (null when the form can be saved)
export function validateCampaign(campaign, isNew) {
    const errors = {};
    if (isNew && !isValidKey(campaign.key)) {
        errors.key = 'invalidKey';
    }
    if (!String(campaign.name ?? '').trim()) {
        errors.name = 'required';
    }
    const batch = Number(campaign.refillBatch);
    if (!Number.isInteger(batch) || batch < 1 || batch > 5000) {
        errors.refillBatch = 'invalidBatch';
    }
    const ttl = campaign.codeTtlDays;
    if (ttl !== null && ttl !== '' && ttl !== undefined && (!Number.isInteger(Number(ttl)) || Number(ttl) < 1 || Number(ttl) > 3650)) {
        errors.codeTtlDays = 'invalidTtl';
    }

    return Object.keys(errors).length > 0 ? errors : null;
}
