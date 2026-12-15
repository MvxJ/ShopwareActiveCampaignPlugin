import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync, existsSync } from 'node:fs';
import { join } from 'node:path';

// Every administration snippet file has the same keys in en-GB, de-DE and pl-PL, and no empty text.
const MODULES = join(import.meta.dirname, '../../src/Resources/app/administration/src/module');
const LOCALES = ['en-GB', 'de-DE', 'pl-PL'];

function flatten(object, prefix = '') {
    return Object.entries(object).flatMap(([key, value]) => (value !== null && typeof value === 'object'
        ? flatten(value, `${prefix}${key}.`)
        : [[`${prefix}${key}`, value]]));
}

const modules = readdirSync(MODULES).filter((module) => existsSync(join(MODULES, module, 'snippet', 'en-GB.json')));

test('snippet files exist for the plugin modules', () => {
    assert.ok(modules.includes('mvx-active-campaign'));
});

for (const module of modules) {
    test(`snippets of ${module} have the same keys in every language`, () => {
        const snippets = Object.fromEntries(LOCALES.map((locale) => [
            locale,
            Object.fromEntries(flatten(JSON.parse(readFileSync(join(MODULES, module, 'snippet', `${locale}.json`), 'utf8')))),
        ]));
        const reference = Object.keys(snippets['en-GB']).sort();
        for (const locale of LOCALES) {
            assert.deepEqual(Object.keys(snippets[locale]).sort(), reference, `${module} ${locale}`);
            for (const [key, value] of Object.entries(snippets[locale])) {
                assert.ok(typeof value === 'string' && value.trim() !== '', `${module} ${locale} ${key} is empty`);
            }
        }
    });
}

// The storefront snippet files have the same keys in every language as well.
const STOREFRONT = join(import.meta.dirname, '../../src/Resources/snippet');

test('storefront snippets have the same keys in every language', () => {
    const snippets = Object.fromEntries(LOCALES.map((locale) => [
        locale,
        Object.fromEntries(flatten(JSON.parse(readFileSync(join(STOREFRONT, `mvx-active-campaign.${locale}.json`), 'utf8')))),
    ]));
    const reference = Object.keys(snippets['en-GB']).sort();
    for (const locale of LOCALES) {
        assert.deepEqual(Object.keys(snippets[locale]).sort(), reference, `storefront ${locale}`);
        for (const [key, value] of Object.entries(snippets[locale])) {
            assert.ok(typeof value === 'string' && value.trim() !== '', `storefront ${locale} ${key} is empty`);
        }
    }
});
