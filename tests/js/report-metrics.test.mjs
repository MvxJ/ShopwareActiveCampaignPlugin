import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    automationRow, campaignIdFromCode, campaignRow, closestRevenuePeriod, fromMinorUnits, goalRow, presetRange, rate, revenueSeries,
} from '../../src/Resources/app/administration/src/module/mvx-active-campaign/report-metrics.js';

test('rates handle a zero total', () => {
    assert.equal(rate(1, 3), 33.3);
    assert.equal(rate(5, 0), null);
    assert.equal(rate(undefined, 10), 0);
});

test('rows get their derived metrics', () => {
    const campaign = campaignRow({ sent: 200, uniqueOpens: 80, uniqueClicks: 20, unsubscribes: 2, hardBounces: 1, softBounces: 3 });
    assert.deepEqual([campaign.openRate, campaign.clickRate, campaign.unsubscribeRate, campaign.bounces], [40, 10, 1, 4]);
    assert.equal(campaignRow({}).openRate, null);
    assert.equal(automationRow({ entered: 10, exited: 4 }).active, 6);
    assert.equal(automationRow({ entered: 1, exited: 3 }).active, 0);
    assert.equal(goalRow({ completed: 5, entered: 20 }).rate, 25);
    assert.equal(fromMinorUnits(123450), 1234.5);
});

test('ranges and revenue periods', () => {
    assert.deepEqual(presetRange(30, new Date('2026-12-14T15:00:00Z')), { from: '2026-11-15', to: '2026-12-14' });
    assert.deepEqual(presetRange(1, new Date('2026-12-14T00:00:00Z')), { from: '2026-12-14', to: '2026-12-14' });
    assert.equal(closestRevenuePeriod('2026-11-15', '2026-12-14'), '30d');
    assert.equal(closestRevenuePeriod('2026-12-01', '2026-12-14'), '7d');
    assert.equal(closestRevenuePeriod('2026-01-01', '2026-12-14'), '365d');
});

test('attribution codes carry the campaign id', () => {
    assert.equal(campaignIdFromCode('ac-123', 'ac'), '123');
    assert.equal(campaignIdFromCode('AC_45_mail', 'ac'), '45');
    assert.equal(campaignIdFromCode('ac-summer', 'ac'), null);
    assert.equal(campaignIdFromCode('x.ac-1', 'x.'), null);
    assert.equal(campaignIdFromCode('x.1', 'x.'), '1');
    assert.equal(campaignIdFromCode('', 'ac'), null);
});

test('revenue series uses timestamps', () => {
    assert.deepEqual(revenueSeries([{ date: '2026-12-01', revenue: 10 }]), [{ x: Date.parse('2026-12-01T00:00:00Z'), y: 10 }]);
    assert.deepEqual(revenueSeries(null), []);
});
