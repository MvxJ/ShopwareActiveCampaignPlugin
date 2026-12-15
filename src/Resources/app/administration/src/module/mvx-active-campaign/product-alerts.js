// Helpers of the product alert card and page (same limits as ProductAlert\Settings\AlertSettings).
export const DEFAULT_SETTINGS = {
    backInStock: true,
    priceDrop: true,
    thresholdPercent: 10,
    wishlistPriceDrop: false,
    doubleOptIn: 'guests',
    consentMode: 'transactional',
    listId: null,
    settleMinutes: 10,
    cooldownHours: 24,
    contactGapMinutes: 30,
    ttlDays: 90,
};

const LIMITS = {
    settleMinutes: [0, 1440],
    cooldownHours: [0, 720],
    contactGapMinutes: [0, 1440],
    ttlDays: [1, 365],
};

export const STATUSES = ['pending', 'active', 'notified', 'expired', 'cancelled'];
export const TYPES = ['back_in_stock', 'price_drop'];

function isWhole(value, [min, max]) {
    const number = Number(value);

    return value !== '' && value !== null && Number.isInteger(number) && number >= min && number <= max;
}

// Problems of the settings form, keyed by field (null when it can be saved)
export function validateSettings(settings) {
    const errors = {};
    const threshold = Number(settings.thresholdPercent);
    if (!Number.isFinite(threshold) || threshold < 1 || threshold > 90) {
        errors.thresholdPercent = 'invalidThreshold';
    }
    Object.keys(LIMITS).forEach((key) => {
        if (!isWhole(settings[key], LIMITS[key])) {
            errors[key] = 'invalidNumber';
        }
    });

    return Object.keys(errors).length > 0 ? errors : null;
}

// Request body of the settings: numbers as numbers, an empty list as null
export function settingsBody(settings) {
    const body = { ...DEFAULT_SETTINGS, ...settings };
    ['thresholdPercent', ...Object.keys(LIMITS)].forEach((key) => {
        body[key] = Number(body[key]);
    });
    body.listId = body.listId ? Number(body.listId) : null;

    return body;
}

export function statusVariant(status) {
    return {
        pending: 'warning',
        active: 'info',
        notified: 'success',
        expired: 'neutral',
        cancelled: 'neutral',
    }[status] || 'neutral';
}

export function missingFields(fields) {
    return (fields || []).filter((field) => !field.id).map((field) => field.perstag);
}

// Warnings of the card: module, event tracking, notification list and fields
export function warnings(status) {
    if (!status) {
        return [];
    }
    const result = [];
    if (!status.moduleOn) {
        result.push('moduleOff');
    }
    if (!status.eventTracking) {
        result.push('eventTracking');
    }
    if (!status.settings?.listId) {
        result.push('noList');
    }
    if (missingFields(status.fields).length > 0) {
        result.push('fields');
    }

    return result;
}
