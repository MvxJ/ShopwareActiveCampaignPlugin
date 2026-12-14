import { test } from 'node:test';
import assert from 'node:assert/strict';
import { normalizeEventName, parseOptions, parsePage } from '../../src/Resources/app/storefront/src/helper/options.js';

test('parses the server options', () => {
    const options = parseOptions({ accountId: '123', site: true, events: true, pageUrl: '/p', eventUrl: '/e', page: { type: 'product', id: 'A'.repeat(32) } });
    assert.deepEqual(options, { accountId: '123', site: true, events: true, pageUrl: '/p', eventUrl: '/e', page: { type: 'product', id: 'a'.repeat(32) } });
});

test('site tracking needs a numeric account id', () => {
    assert.equal(parseOptions({ accountId: 'abc', site: true }).site, false);
    assert.equal(parseOptions(null).site, false);
    assert.equal(parseOptions(null).events, false);
});

test('validates the page reference', () => {
    assert.equal(parsePage({ type: 'product', id: 'nope' }), null);
    assert.equal(parsePage({ type: 'cart', id: 'a'.repeat(32) }), null);
    assert.deepEqual(parsePage({ type: 'search', term: '  shirt ' }), { type: 'search', term: 'shirt' });
    assert.equal(parsePage({ type: 'search', term: ' ' }), null);
});

test('normalizes custom event names', () => {
    assert.equal(normalizeEventName(' Popup_Shown '), 'popup_shown');
    assert.equal(normalizeEventName('with space'), null);
    assert.equal(normalizeEventName('a'.repeat(33)), null);
    assert.equal(normalizeEventName(1), null);
});
