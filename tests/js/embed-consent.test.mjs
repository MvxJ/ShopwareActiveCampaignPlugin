import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createScriptLoader, embedConsentFromCookieUpdate, hasEmbedConsent } from '../../src/Resources/app/storefront/src/helper/embed-consent.js';

function fakeDocument() {
    const scripts = [];

    return {
        scripts,
        createElement: () => ({}),
        body: { appendChild: (element) => scripts.push(element) },
    };
}

const URL = 'https://shop.activehosted.com/f/embed.php?id=4';

test('reads the forms consent cookie', () => {
    assert.equal(hasEmbedConsent(''), false);
    assert.equal(hasEmbedConsent('mvx-active-campaign-tracking=1'), false);
    assert.equal(hasEmbedConsent('a=1; mvx-active-campaign-forms=1'), true);
    assert.equal(hasEmbedConsent('mvx-active-campaign-forms='), false);
});

test('reads the consent from the cookie manager event', () => {
    assert.equal(embedConsentFromCookieUpdate({ 'mvx-active-campaign-forms': true }), true);
    assert.equal(embedConsentFromCookieUpdate({ 'mvx-active-campaign-forms': false }), false);
    assert.equal(embedConsentFromCookieUpdate({ other: true }), null);
    assert.equal(embedConsentFromCookieUpdate(null), null);
});

test('no script before consent, exactly one after', () => {
    const doc = fakeDocument();
    const loader = createScriptLoader(doc);
    assert.equal(doc.scripts.length, 0, 'nothing is loaded by creating the loader');

    assert.equal(loader.load(URL), true);
    assert.equal(loader.load(URL), false);
    assert.equal(doc.scripts.length, 1);
    assert.equal(doc.scripts[0].src, URL);
    assert.equal(doc.scripts[0].async, true);
});

test('refuses scripts from other hosts', () => {
    const doc = fakeDocument();
    const loader = createScriptLoader(doc);
    assert.equal(loader.load('https://evil.example.com/f/embed.php?id=1'), false);
    assert.equal(loader.load('http://shop.activehosted.com/f/embed.php?id=1'), false);
    assert.equal(doc.scripts.length, 0);
});
