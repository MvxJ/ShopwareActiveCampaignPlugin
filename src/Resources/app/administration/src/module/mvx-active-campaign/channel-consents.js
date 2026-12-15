// Helpers of the SMS/WhatsApp consent card (same rules as Contact\ChannelConsent\ChannelConsentSettings).
export const CHANNELS = ['sms', 'whatsapp'];
export const CAPTURE_POINTS = ['registration', 'checkout', 'account'];

export const DEFAULT_SETTINGS = {
    enabled: false,
    channels: ['sms'],
    capturePoints: [...CAPTURE_POINTS],
    smsListId: null,
    tags: true,
    defaultPhoneCountry: null,
    texts: {},
};

// Request body of the settings: known channels and points only, list id as number, empty texts left out
export function settingsBody(settings) {
    const body = { ...DEFAULT_SETTINGS, ...settings };
    const texts = {};
    CHANNELS.forEach((channel) => {
        const text = (body.texts && body.texts[channel]) || '';
        if (text.trim() !== '') {
            texts[channel] = text.trim();
        }
    });
    const country = (body.defaultPhoneCountry || '').trim().toUpperCase();

    return {
        enabled: body.enabled === true,
        channels: CHANNELS.filter((channel) => (body.channels || []).includes(channel)),
        capturePoints: CAPTURE_POINTS.filter((point) => (body.capturePoints || []).includes(point)),
        smsListId: body.smsListId ? Number(body.smsListId) : null,
        tags: body.tags !== false,
        defaultPhoneCountry: country === '' ? null : country,
        texts,
    };
}

// Problems of the form before saving (null when it can be saved)
export function validateSettings(settings, phoneAllowed) {
    if (!settings.enabled) {
        return null;
    }
    if (!phoneAllowed) {
        return 'phoneOff';
    }
    if (!settings.channels || settings.channels.length === 0) {
        return 'noChannel';
    }
    if (settings.defaultPhoneCountry && !/^[A-Za-z]{2}$/.test(settings.defaultPhoneCountry.trim())) {
        return 'country';
    }

    return null;
}

// Warnings of the card: phone numbers not sent, SMS list experimental, missing fields
export function warnings(status) {
    if (!status) {
        return [];
    }
    const result = [];
    if (!status.phoneAllowed) {
        result.push('phoneOff');
    }
    if (status.settings && status.settings.smsListId) {
        result.push('smsList');
    }
    if (status.settings && status.settings.enabled && missingFields(status.fields, status.settings.channels).length > 0) {
        result.push('fields');
    }

    return result;
}

export function missingFields(fields, channels = CHANNELS) {
    const prefixes = (channels || []).map((channel) => `SW_${channel.toUpperCase()}_CONSENT`);

    return (fields || [])
        .filter((field) => !field.id && prefixes.some((prefix) => field.perstag.startsWith(prefix)))
        .map((field) => field.perstag);
}
