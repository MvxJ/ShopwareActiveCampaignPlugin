import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    DEFAULT_SETTINGS,
    missingFields,
    settingsBody,
    statusVariant,
    validateSettings,
    warnings,
} from '../../src/Resources/app/administration/src/module/mvx-active-campaign/product-alerts.js';
import { emailField, responseView } from '../../src/Resources/app/storefront/src/helper/product-alert.js';

test('settings are validated with the server limits', () => {
    assert.equal(validateSettings(DEFAULT_SETTINGS), null);
    assert.deepEqual(validateSettings({ ...DEFAULT_SETTINGS, thresholdPercent: 0.5, ttlDays: 0, settleMinutes: '', cooldownHours: 1.5 }), {
        thresholdPercent: 'invalidThreshold',
        ttlDays: 'invalidNumber',
        settleMinutes: 'invalidNumber',
        cooldownHours: 'invalidNumber',
    });
    assert.deepEqual(validateSettings({ ...DEFAULT_SETTINGS, thresholdPercent: 'x', contactGapMinutes: null }), {
        thresholdPercent: 'invalidThreshold',
        contactGapMinutes: 'invalidNumber',
    });
});

test('the request body has numbers and an empty list as null', () => {
    const body = settingsBody({ thresholdPercent: '12.5', ttlDays: '30', listId: '' });
    assert.equal(body.thresholdPercent, 12.5);
    assert.equal(body.ttlDays, 30);
    assert.equal(body.listId, null);
    assert.equal(body.backInStock, true);
    assert.equal(settingsBody({ listId: '7' }).listId, 7);
});

test('status labels and warnings of the card', () => {
    assert.equal(statusVariant('notified'), 'success');
    assert.equal(statusVariant('pending'), 'warning');
    assert.equal(statusVariant('other'), 'neutral');
    assert.deepEqual(warnings(null), []);
    assert.deepEqual(missingFields([{ perstag: 'SW_ALERT_URL', id: null }, { perstag: 'SW_ALERT_TYPE', id: 3 }]), ['SW_ALERT_URL']);
    assert.deepEqual(missingFields(undefined), []);
    assert.deepEqual(
        warnings({ moduleOn: false, eventTracking: false, settings: {}, fields: [{ perstag: 'SW_ALERT_URL', id: null }] }),
        ['moduleOff', 'eventTracking', 'noList', 'fields'],
    );
    assert.deepEqual(warnings({ moduleOn: true, eventTracking: true, settings: { listId: 4 }, fields: [] }), []);
});

test('logged-in customers do not type their e-mail', () => {
    assert.deepEqual(emailField({ loggedIn: true, prefill: { email: 'a@example.com' } }), { showEmail: false, email: 'a@example.com' });
    assert.deepEqual(emailField({ loggedIn: true, prefill: {} }), { showEmail: true, email: '' });
    assert.deepEqual(emailField({ loggedIn: false, prefill: { email: 'x' } }), { showEmail: true, email: '' });
    assert.deepEqual(emailField(null), { showEmail: true, email: '' });
});

test('responses of the subscribe route', () => {
    assert.deepEqual(responseView(200, { status: 'active', message: 'Done' }, 'General'), { kind: 'success', message: 'Done' });
    assert.deepEqual(responseView(200, { status: 'pending_confirmation', message: '' }, 'General'), { kind: 'success', message: 'General' });
    assert.deepEqual(responseView(400, { code: 'MVX_ACTIVE_CAMPAIGN__PRODUCT_ALERT_INVALID_EMAIL', message: 'E-mail' }, 'General'), { kind: 'field', message: 'E-mail', field: 'email' });
    assert.deepEqual(responseView(400, { code: 'MVX_ACTIVE_CAMPAIGN__PRODUCT_ALERT_CONSENT_REQUIRED', message: 'Consent' }, 'General').field, 'consent');
    assert.deepEqual(responseView(429, { code: 'X', message: 'Later' }, 'General'), { kind: 'error', message: 'Later' });
    assert.deepEqual(responseView(0, null, 'General'), { kind: 'error', message: 'General' });
    assert.deepEqual(responseView(200, [{ alert: '<p>captcha</p>' }, null], 'General'), { kind: 'captcha', message: '', html: '<p>captcha</p>' });
});
