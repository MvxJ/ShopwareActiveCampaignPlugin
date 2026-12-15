import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    DEFAULT_SETTINGS,
    missingFields,
    settingsBody,
    validateSettings,
    warnings,
} from '../../src/Resources/app/administration/src/module/mvx-active-campaign/channel-consents.js';

test('the request body keeps known channels and points and drops empty texts', () => {
    assert.deepEqual(settingsBody({}), { ...DEFAULT_SETTINGS, capturePoints: ['registration', 'checkout', 'account'] });
    assert.deepEqual(settingsBody({
        enabled: true,
        channels: ['whatsapp', 'fax', 'sms'],
        capturePoints: ['account', 'popup'],
        smsListId: '12',
        tags: false,
        defaultPhoneCountry: ' pl ',
        texts: { sms: '  ', whatsapp: ' Text ' },
    }), {
        enabled: true,
        channels: ['sms', 'whatsapp'],
        capturePoints: ['account'],
        smsListId: 12,
        tags: false,
        defaultPhoneCountry: 'PL',
        texts: { whatsapp: 'Text' },
    });
    assert.equal(settingsBody({ channels: null, capturePoints: null, texts: null }).channels.length, 0);
});

test('the form is validated before saving', () => {
    assert.equal(validateSettings({ ...DEFAULT_SETTINGS }, false), null, 'off can always be saved');
    assert.equal(validateSettings({ ...DEFAULT_SETTINGS, enabled: true }, false), 'phoneOff');
    assert.equal(validateSettings({ ...DEFAULT_SETTINGS, enabled: true, channels: [] }, true), 'noChannel');
    assert.equal(validateSettings({ ...DEFAULT_SETTINGS, enabled: true, defaultPhoneCountry: 'POL' }, true), 'country');
    assert.equal(validateSettings({ ...DEFAULT_SETTINGS, enabled: true, defaultPhoneCountry: 'de' }, true), null);
    assert.equal(validateSettings({ ...DEFAULT_SETTINGS, enabled: true, channels: null }, true), 'noChannel');
});

test('warnings and missing fields of the card', () => {
    const fields = [
        { perstag: 'SW_SMS_CONSENT', id: 1 },
        { perstag: 'SW_SMS_CONSENT_DATE', id: null },
        { perstag: 'SW_WHATSAPP_CONSENT', id: null },
        { perstag: 'SW_WHATSAPP_CONSENT_DATE', id: null },
    ];
    assert.deepEqual(warnings(null), []);
    assert.deepEqual(warnings({ phoneAllowed: true, settings: { ...DEFAULT_SETTINGS }, fields }), []);
    assert.deepEqual(warnings({ phoneAllowed: false, settings: { ...DEFAULT_SETTINGS, enabled: true, smsListId: 3 }, fields }), ['phoneOff', 'smsList', 'fields']);
    assert.deepEqual(warnings({ phoneAllowed: true }), []);
    assert.deepEqual(missingFields(fields, ['sms']), ['SW_SMS_CONSENT_DATE']);
    assert.deepEqual(missingFields(fields), ['SW_SMS_CONSENT_DATE', 'SW_WHATSAPP_CONSENT', 'SW_WHATSAPP_CONSENT_DATE']);
    assert.deepEqual(missingFields(null, null), []);
});
