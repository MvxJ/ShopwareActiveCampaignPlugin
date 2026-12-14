import { test } from 'node:test';
import assert from 'node:assert/strict';
import { acCookieNames, cookieDomains, expiredCookieStrings } from '../../src/Resources/app/storefront/src/helper/ac-cookies.js';
import { formsFromBridgeEvent } from '../../src/Resources/app/storefront/src/helper/consent-state.js';
import { embedConsentCookieString } from '../../src/Resources/app/storefront/src/helper/embed-consent.js';

test('names the ActiveCampaign tracking cookies of the account', () => {
    assert.deepEqual(acCookieNames('1234'), ['prism_1234', 'ac_enable_tracking']);
    assert.deepEqual(acCookieNames(null), ['ac_enable_tracking']);
    assert.deepEqual(acCookieNames('1;x'), ['ac_enable_tracking']);
});

test('expires the cookies on the host and every parent domain', () => {
    assert.deepEqual(cookieDomains('shop.example.co.uk'), ['', '.shop.example.co.uk', '.example.co.uk', '.co.uk']);
    assert.deepEqual(cookieDomains('localhost'), ['']);
    assert.deepEqual(cookieDomains('127.0.0.1'), ['']);

    const strings = expiredCookieStrings(['prism_1'], 'www.example.com');
    assert.equal(strings.length, 3);
    assert.match(strings[0], /^prism_1=; path=\/; max-age=0; expires=Thu, 01 Jan 1970 00:00:00 GMT$/);
    assert.match(strings[2], /; domain=\.example\.com$/);
});

test('reads the forms consent of the CMP bridge', () => {
    assert.equal(formsFromBridgeEvent({ granted: true, forms: true }), true);
    assert.equal(formsFromBridgeEvent({ forms: false }), false);
    assert.equal(formsFromBridgeEvent({ granted: true }), null);
    assert.equal(formsFromBridgeEvent(null), null);
    assert.match(embedConsentCookieString(true, true), /^mvx-active-campaign-forms=1; path=\/; max-age=2592000; SameSite=Lax; Secure$/);
    assert.match(embedConsentCookieString(false, false), /=; path=\/; max-age=0; SameSite=Lax$/);
});
