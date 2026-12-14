// Custom object tab helpers. Pure functions (no Shopware globals) so they can be tested with node --test.

// Banner of the tab: plan without custom objects, plan not known yet, or nothing.
export function availabilityNotice(availability) {
    if (availability === 'unavailable') {
        return { variant: 'warning', key: 'unavailable' };
    }
    if (availability !== 'available') {
        return { variant: 'info', key: 'unknown' };
    }

    return null;
}

// Snippet key and parameters of the schema state of a type.
export function schemaStatus(type) {
    const schema = type && type.schema;
    if (!schema) {
        return { key: 'notCreated', params: {} };
    }
    if (schema.status === 'ready') {
        return { key: 'ready', params: { version: schema.version } };
    }

    return { key: schema.status || 'error', params: { error: schema.lastError || '' } };
}

// Switch value of a type in the connection form (custom_object_settings), off by default.
export function isTypeEnabled(settings, key) {
    return !!(settings && settings[key] && settings[key].enabled);
}

// New settings object with the switch of the type changed.
export function withTypeEnabled(settings, key, enabled) {
    return { ...(settings || {}), [key]: { enabled: !!enabled } };
}
