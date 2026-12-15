import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    isValidKey,
    needsAttention,
    normalizeKey,
    perstagOf,
    statusVariant,
    validateCampaign,
} from '../../src/Resources/app/administration/src/module/mvx-active-campaign/coupons.js';

test('keys are normalized like the server does', () => {
    assert.equal(normalizeKey(' Win Back! '), 'win-back');
    assert.equal(normalizeKey('***'), '');
    assert.equal(normalizeKey('a'.repeat(33)), '');
    assert.equal(normalizeKey(null), '');
    assert.equal(isValidKey('birthday_2026'), true);
    assert.equal(isValidKey('-welcome'), false);
    assert.equal(isValidKey(undefined), false);
});

test('the personalization tag of a campaign', () => {
    assert.equal(perstagOf('win-back'), '%SW_COUPON_WIN_BACK%');
    assert.equal(perstagOf(undefined), '%SW_COUPON_%');
});

test('status variants and attention', () => {
    assert.equal(statusVariant('ok'), 'success');
    assert.equal(statusVariant('low'), 'warning');
    assert.equal(statusVariant('broken'), 'danger');
    assert.equal(statusVariant('other'), 'neutral');
    assert.equal(needsAttention({ active: true, status: 'exhausted' }), true);
    assert.equal(needsAttention({ active: false, status: 'broken' }), false);
    assert.equal(needsAttention(null), false);
});

test('the edit form is checked before saving', () => {
    assert.equal(validateCampaign({ key: 'welcome', name: 'Welcome', refillBatch: 200, codeTtlDays: null }, true), null);
    assert.equal(validateCampaign({ key: 'Bad Key', name: 'x', refillBatch: 200, codeTtlDays: '' }, false), null, 'the key of a saved campaign is not checked');
    assert.deepEqual(validateCampaign({ key: 'Bad Key', name: ' ', refillBatch: 0, codeTtlDays: 9999 }, true), {
        key: 'invalidKey',
        name: 'required',
        refillBatch: 'invalidBatch',
        codeTtlDays: 'invalidTtl',
    });
    assert.deepEqual(validateCampaign({ key: 'a', name: 'a', refillBatch: 5001, codeTtlDays: 1.5 }, true), { refillBatch: 'invalidBatch', codeTtlDays: 'invalidTtl' });
});
