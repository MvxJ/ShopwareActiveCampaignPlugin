import { test } from 'node:test';
import assert from 'node:assert/strict';
import { groupErrors, isVisible, parseState, prefillValues, targetFromPointer } from '../../src/Resources/app/storefront/src/helper/form-state.js';

const guest = parseState({ loggedIn: false });
const customer = parseState({ loggedIn: true, prefill: { email: 'a@example.com', firstName: 'Ann', lastName: '' }, subscribedLists: [3, '7'], newsletter: true });

test('maps violation pointers to field targets', () => {
    assert.equal(targetFromPointer('/fields/email'), 'email');
    assert.equal(targetFromPointer('/fields/field:12'), 'field:12');
    assert.equal(targetFromPointer('/consent'), 'consent');
    assert.equal(targetFromPointer('/other'), null);
    assert.equal(targetFromPointer(undefined), null);
});

test('groups errors per rendered field, the rest goes to the form', () => {
    const result = groupErrors([
        { pointer: '/fields/email', message: 'Required' },
        { pointer: '/fields/email', message: 'Second' },
        { pointer: '/consent', message: 'Consent' },
        { pointer: '/fields/unknown', message: 'Unknown' },
        { message: 'Captcha' },
    ], ['email', 'consent']);

    assert.deepEqual(result.fields, { email: 'Required', consent: 'Consent' });
    assert.deepEqual(result.form, ['Unknown', 'Captcha']);
});

test('applies the visibility rules', () => {
    assert.equal(isVisible('all', customer, 3), true);
    assert.equal(isVisible('guests', guest, null), true);
    assert.equal(isVisible('guests', customer, null), false);
    assert.equal(isVisible('notSubscribed', guest, 3), true);
    assert.equal(isVisible('notSubscribed', customer, 3), false);
    assert.equal(isVisible('notSubscribed', customer, 7), false);
    assert.equal(isVisible('notSubscribed', customer, 9), true);
    assert.equal(isVisible('notSubscribed', customer, null), false, 'no list: the newsletter status decides');
    assert.equal(isVisible('notSubscribed', parseState({ loggedIn: true }), null), true);
});

test('prefills only non-empty standard values of logged-in customers', () => {
    assert.deepEqual(prefillValues(guest), {});
    assert.deepEqual(prefillValues(customer), { email: 'a@example.com', firstName: 'Ann' });
});

test('normalizes an invalid state', () => {
    assert.deepEqual(parseState('nope'), { loggedIn: false, prefill: {}, subscribedLists: [], newsletter: false });
});
