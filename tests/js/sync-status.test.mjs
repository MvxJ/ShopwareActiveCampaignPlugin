import { test } from 'node:test';
import assert from 'node:assert/strict';
import { badgeVariant, connectionVariant, isGivenUp, recordRoute, totals, worstStatus } from '../../src/Resources/app/administration/src/module/mvx-active-campaign/sync-status.js';
import { logFilters, syncRecordFilters } from '../../src/Resources/app/administration/src/module/mvx-active-campaign/sync-filters.js';

test('the worst status of a record wins', () => {
    assert.equal(worstStatus([]), null);
    assert.equal(worstStatus(null), null);
    assert.equal(worstStatus([{ status: 'synced' }, { status: 'skipped' }]), 'skipped');
    assert.equal(worstStatus([{ status: 'synced' }, { status: 'pending' }, { status: 'skipped' }]), 'pending');
    assert.equal(worstStatus([{ status: 'failed' }, { status: 'pending' }]), 'failed');
    assert.equal(worstStatus([{ status: 'unknown' }]), null);
});

test('badges distinguish retrying and given-up failures', () => {
    assert.equal(badgeVariant('synced'), 'success');
    assert.equal(badgeVariant('pending'), 'info');
    assert.equal(badgeVariant('failed'), 'warning');
    assert.equal(badgeVariant('failed', true), 'danger');
    assert.equal(badgeVariant('skipped'), 'neutral');
    assert.equal(badgeVariant(undefined), 'neutral');
    assert.equal(isGivenUp({ status: 'failed', nextAttemptAt: null }), true);
    assert.equal(isGivenUp({ status: 'failed', nextAttemptAt: '2026-01-01T00:00:00+00:00' }), false);
    assert.equal(isGivenUp({ status: 'synced' }), false);
});

test('connection badges', () => {
    assert.equal(connectionVariant('ok'), 'success');
    assert.equal(connectionVariant('invalid_credentials'), 'danger');
    assert.equal(connectionVariant('ok', false), 'neutral');
});

test('dashboard totals add up all remote types', () => {
    assert.deepEqual(totals({
        contact: { counts: { synced: 3, pending: 1, failed: 2, skipped: 0 }, givenUp: 1 },
        ecom_order: { counts: { synced: 5, pending: 0, failed: 0, skipped: 4 }, givenUp: 0 },
    }), { synced: 8, pending: 1, failed: 2, skipped: 4, givenUp: 1 });
    assert.deepEqual(totals(undefined), { synced: 0, pending: 0, failed: 0, skipped: 0, givenUp: 0 });
});

test('records link to their detail page', () => {
    assert.deepEqual(recordRoute('customer', 'abc'), { name: 'sw.customer.detail', params: { id: 'abc' } });
    assert.deepEqual(recordRoute('order', 'abc'), { name: 'sw.order.detail', params: { id: 'abc' } });
    assert.equal(recordRoute('newsletter_recipient', 'abc'), null);
    assert.equal(recordRoute('customer', null), null);
});

test('sync record filters become criteria filters', () => {
    assert.deepEqual(syncRecordFilters({}), []);
    assert.deepEqual(syncRecordFilters({ connectionId: 'c', remoteType: 'contact', givenUp: true, errorCode: 'http_4', from: '2026-01-01' }), [
        { type: 'equals', field: 'connectionId', value: 'c' },
        { type: 'equals', field: 'remoteType', value: 'contact' },
        { type: 'equals', field: 'status', value: 'failed' },
        { type: 'equals', field: 'nextAttemptAt', value: null },
        { type: 'contains', field: 'lastErrorCode', value: 'http_4' },
        { type: 'range', field: 'updatedAt', parameters: { gte: '2026-01-01' } },
    ]);
});

test('log filters search message and code', () => {
    assert.deepEqual(logFilters({ level: 'error', term: '429' }), [
        { type: 'equals', field: 'level', value: 'error' },
        { type: 'multi', operator: 'OR', queries: [
            { type: 'contains', field: 'message', value: '429' },
            { type: 'contains', field: 'code', value: '429' },
        ] },
    ]);
});
