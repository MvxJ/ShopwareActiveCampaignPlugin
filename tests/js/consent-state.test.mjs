import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    CONSENT_COOKIE,
    consentCookieString,
    consentFromBridgeEvent,
    consentFromCookieUpdate,
    createConsentState,
    hasConsentCookie,
} from '../../src/Resources/app/storefront/src/helper/consent-state.js';

test('reads the consent cookie', () => {
    assert.equal(hasConsentCookie(''), false);
    assert.equal(hasConsentCookie('a=1; mvx-active-campaign-tracking=1; b=2'), true);
    assert.equal(hasConsentCookie('mvx-active-campaign-tracking=0'), false);
    assert.equal(hasConsentCookie('xmvx-active-campaign-tracking=1'), false);
});

test('builds the cookie string for grant and revoke', () => {
    assert.match(consentCookieString(true, true), /^mvx-active-campaign-tracking=1; path=\/; max-age=2592000; SameSite=Lax; Secure$/);
    assert.match(consentCookieString(false, false), /=; path=\/; max-age=0; SameSite=Lax$/);
});

test('maps Shopware cookie updates and the CMP bridge event', () => {
    assert.equal(consentFromCookieUpdate({ [CONSENT_COOKIE]: true }), true);
    assert.equal(consentFromCookieUpdate({ [CONSENT_COOKIE]: false }), false);
    assert.equal(consentFromCookieUpdate({ other: true }), null);
    assert.equal(consentFromCookieUpdate(null), null);
    assert.equal(consentFromBridgeEvent({ granted: true }), true);
    assert.equal(consentFromBridgeEvent({ granted: 'yes' }), null);
});

test('starts once, stops on revoke, resumes without a second start', () => {
    const state = createConsentState(false);
    assert.equal(state.start(), 'none', 'no consent: nothing starts');
    assert.equal(state.update(false), 'none');
    assert.equal(state.update(true), 'start');
    assert.equal(state.isStarted(), true);
    assert.equal(state.update(true), 'none');
    assert.equal(state.update(false), 'revoke');
    assert.equal(state.isGranted(), false);
    assert.equal(state.update(true), 'grant', 'the script is loaded only once');
});

test('starts on load when the cookie is there', () => {
    const state = createConsentState(true);
    assert.equal(state.start(), 'start');
    assert.equal(state.start(), 'none');
});
