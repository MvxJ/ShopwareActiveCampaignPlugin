import test from 'node:test';
import assert from 'node:assert/strict';
import { availabilityNotice, isTypeEnabled, schemaStatus, withTypeEnabled } from '../../src/Resources/app/administration/src/module/mvx-active-campaign/custom-objects.js';

test('the notice tells about a plan without custom objects or an untested plan', () => {
    assert.deepEqual(availabilityNotice('unavailable'), { variant: 'warning', key: 'unavailable' });
    assert.deepEqual(availabilityNotice('unknown'), { variant: 'info', key: 'unknown' });
    assert.deepEqual(availabilityNotice(undefined), { variant: 'info', key: 'unknown' });
    assert.equal(availabilityNotice('available'), null);
});

test('schema states map to snippet keys', () => {
    assert.deepEqual(schemaStatus({ schema: null }), { key: 'notCreated', params: {} });
    assert.deepEqual(schemaStatus({ schema: { status: 'ready', version: 2 } }), { key: 'ready', params: { version: 2 } });
    assert.deepEqual(schemaStatus({ schema: { status: 'error', lastError: 'Type conflict' } }), { key: 'error', params: { error: 'Type conflict' } });
});

test('type switches are off by default and changed without mutating the settings', () => {
    const settings = { wishlist_item: { enabled: true } };
    assert.equal(isTypeEnabled(settings, 'wishlist_item'), true);
    assert.equal(isTypeEnabled(settings, 'product_review'), false);
    assert.equal(isTypeEnabled(null, 'product_review'), false);
    const changed = withTypeEnabled(settings, 'product_review', true);
    assert.deepEqual(changed, { wishlist_item: { enabled: true }, product_review: { enabled: true } });
    assert.deepEqual(settings, { wishlist_item: { enabled: true } });
});
