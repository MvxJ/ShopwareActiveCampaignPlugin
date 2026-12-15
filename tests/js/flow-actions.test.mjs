import { test } from 'node:test';
import assert from 'node:assert/strict';
import { escapeHtml, isConnectionBound, needsConsent, titleKey, typeOf, validateConfig } from '../../src/Resources/app/administration/src/module/sw-flow/actions.js';

test('recognises only the plugin actions', () => {
    assert.equal(typeOf('action.mvx_active_campaign.add_tag'), 'add_tag');
    assert.equal(typeOf('action.mvx_active_campaign.create_deal'), 'create_deal');
    assert.equal(typeOf('action.mvx_active_campaign.create_quote'), null);
    assert.equal(typeOf('action.add.order.tag'), null);
    assert.equal(typeOf(undefined), null);
});

test('derives the core label key of an action', () => {
    assert.equal(titleKey('action.mvx_active_campaign.add_tag'), 'mvx_active_campaignAdd_tag');
});

test('marks connection-bound and consent actions', () => {
    assert.equal(isConnectionBound('add_tag'), false);
    assert.equal(isConnectionBound('subscribe_list'), true);
    assert.equal(needsConsent('track_event'), true);
    assert.equal(needsConsent('unsubscribe_list'), false);
});

test('validates configs like the server', () => {
    assert.deepEqual(validateConfig('add_tag', { tags: [] }), { tags: 'required' });
    assert.deepEqual(validateConfig('add_tag', { tags: ['a,b'] }), { tags: 'invalidTag' });
    assert.deepEqual(validateConfig('add_tag', { tags: ['vip'] }), {});
    assert.deepEqual(validateConfig('subscribe_list', {}), { connectionId: 'required', listId: 'required' });
    assert.deepEqual(validateConfig('track_event', { eventName: 'Bad Name' }), { eventName: 'invalidEventName' });
    assert.deepEqual(validateConfig('update_field', { connectionId: 'x', field: 'field:3', value: 'a' }), {});
});

test('escapes descriptions', () => {
    assert.equal(escapeHtml('<b>"x"</b>'), '&lt;b&gt;&quot;x&quot;&lt;/b&gt;');
});

test('CRM actions: note text and task title are required, the note needs no connection', () => {
    assert.equal(isConnectionBound('add_note'), false);
    assert.equal(isConnectionBound('create_task'), true);
    assert.deepEqual(validateConfig('add_note', { text: '  ' }), { text: 'required' });
    assert.deepEqual(validateConfig('add_note', { text: 'x'.repeat(5001) }), { text: 'noteTooLong' });
    assert.deepEqual(validateConfig('create_deal', { connectionId: 'c' }), {});
    assert.deepEqual(validateConfig('issue_coupon', { connectionId: 'c' }), { campaignId: 'required' });
    assert.deepEqual(validateConfig('issue_coupon', { connectionId: 'c', campaignId: 'x' }), {});
    assert.equal(typeOf('action.mvx_active_campaign.issue_coupon'), 'issue_coupon');
    assert.deepEqual(validateConfig('create_task', { connectionId: 'c', title: 'Call', dueDays: 400 }), { dueDays: 'invalidDueDays' });
    assert.deepEqual(validateConfig('create_task', { connectionId: 'c', title: '' }), { title: 'required' });
});
