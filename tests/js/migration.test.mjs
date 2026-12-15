import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    canStartDryRun,
    defaultSelection,
    dryRunBody,
    exportName,
    isRunning,
    needsLegacyConnection,
    outcomeVariant,
    reportRows,
    stepOf,
    tiles,
    warnings,
} from '../../src/Resources/app/administration/src/module/mvx-active-campaign/migration.js';

const detected = {
    connections: [{ id: 12, label: 'Mothership' }],
    suggestedConnectionId: 12,
    fields: [{ id: 3, source: 'aggregate.lastOrderDate' }, { id: 4, source: null }],
    warnings: ['recent_writes', 'unknown'],
};

test('the wizard step follows the latest run', () => {
    assert.equal(stepOf(null), 'detect');
    assert.equal(stepOf({ status: 'failed' }), 'detect');
    assert.equal(stepOf({ status: 'dry_run' }), 'dryRun');
    assert.equal(stepOf({ status: 'reviewed' }), 'review');
    assert.equal(stepOf({ status: 'applying' }), 'applying');
    assert.equal(stepOf({ status: 'done' }), 'done');
    assert.equal(stepOf({ status: 'other' }), 'detect');
    assert.equal(isRunning({ status: 'applying' }), true);
    assert.equal(isRunning({ status: 'reviewed' }), false);
    assert.equal(isRunning(null), false);
});

test('the only candidate and every field with a source are preselected', () => {
    assert.deepEqual(defaultSelection(detected), { mode: 'adopt', legacyConnectionId: 12, fields: [3], startSync: true });
    assert.deepEqual(defaultSelection(null), { mode: 'contacts_only', legacyConnectionId: null, fields: [], startSync: true });
});

test('a dry run needs a DeepData connection unless only contacts migrate', () => {
    assert.equal(needsLegacyConnection('parallel'), true);
    assert.equal(canStartDryRun({ mode: 'adopt', legacyConnectionId: null }), false);
    assert.equal(canStartDryRun({ mode: 'adopt', legacyConnectionId: 12 }), true);
    assert.equal(canStartDryRun({ mode: 'contacts_only', legacyConnectionId: null }), true);
    assert.equal(canStartDryRun({ mode: 'other', legacyConnectionId: 12 }), false);
    assert.deepEqual(dryRunBody({ mode: 'adopt', legacyConnectionId: '12', fields: [3], startSync: false }), { mode: 'adopt', legacyConnectionId: 12, fields: [3], startSync: false });
    assert.deepEqual(dryRunBody({ mode: 'contacts_only', legacyConnectionId: 12, fields: [] }), { mode: 'contacts_only', legacyConnectionId: null, fields: [], startSync: true });
});

test('tiles and report rows show the counts of the run', () => {
    assert.deepEqual(tiles({ counts: { totals: { matched: 6, new: 3, conflict: '2' } } }), [
        { key: 'matched', value: 6 },
        { key: 'new', value: 3 },
        { key: 'conflict', value: 2 },
        { key: 'ac_only', value: 0 },
    ]);
    assert.deepEqual(tiles(null).map((tile) => tile.value), [0, 0, 0, 0]);
    assert.deepEqual(reportRows({ order: { matched: 3, ac_only: 1 }, field: { unmapped: 1 } }), [
        { kind: 'order', matched: 3, new: 0, conflict: 0, acOnly: 1, unmapped: 0 },
        { kind: 'field', matched: 0, new: 0, conflict: 0, acOnly: 0, unmapped: 1 },
    ]);
    assert.deepEqual(reportRows(null), []);
});

test('known warnings, outcome colours and the export file name', () => {
    assert.deepEqual(warnings(detected), ['recent_writes']);
    assert.deepEqual(warnings(null), []);
    assert.equal(outcomeVariant('conflict'), 'danger');
    assert.equal(outcomeVariant('matched'), 'success');
    assert.equal(outcomeVariant('ac_only'), 'info');
    assert.equal(outcomeVariant('unmapped'), 'neutral');
    assert.equal(outcomeVariant('x'), 'neutral');
    assert.equal(exportName({ id: 'abc' }, 'csv'), 'activecampaign-migration-abc.csv');
});
