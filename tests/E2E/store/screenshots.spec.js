import { execFileSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { expect, test } from '@playwright/test';
import { TRACKING_ACCOUNT_ID, adminApi, adminLogin, createConnection, resetFake, storefrontSalesChannelId, stubActiveCampaignScripts } from '../helpers.js';

/*
 * Shopware Store screenshots (npm run screenshots, after bin/e2e-up.sh): seeds demo data into the
 * throwaway E2E shop and writes build/store-screenshots/{en,de}/NN-name.png. Never run it against a
 * real shop: it deletes every ActiveCampaign connection and writes into the database.
 */

const OUT = resolve(import.meta.dirname, '../../../build/store-screenshots');
const COMPOSE = resolve(import.meta.dirname, '../compose.yaml');
const uuid = () => crypto.randomUUID().replaceAll('-', '');
const LOCALES = { en: 'en-GB', de: 'de-DE' };

function sql(statement) {
    execFileSync('docker', ['compose', '-f', COMPOSE, '-p', process.env.E2E_PROJECT ?? 'mvxe2e', 'exec', '-T', 'shop',
        'mysql', '-h127.0.0.1', '-uroot', '-proot', 'shopware', '-e', statement], { stdio: ['ignore', 'ignore', 'pipe'] });
}

const demo = {};

/** The administration language of the user admin (the Admin API needs a re-entered password for this). */
function setAdminLocale(localeId) {
    sql(`UPDATE user SET locale_id = UNHEX('${localeId}') WHERE username = 'admin'`);
}

/** Seeds a realistic connection with mappings, metadata, reports, a flow, a rule and a CMS form. */
async function seed() {
    await resetFake();
    const api = await adminApi();
    const salesChannelId = await storefrontSalesChannelId(api);
    const connection = await createConnection(api, {
        name: 'Demo Store',
        doubleOptInMode: 'shopware',
        trackingAccountId: TRACKING_ACCOUNT_ID,
        moduleToggles: { contacts: true, deepData: true, cmsForms: true, flowBuilder: true, ruleBuilder: true, siteTracking: true, eventTracking: true },
    });
    demo.connectionId = connection.id;
    const hex = `UNHEX('${connection.id}')`;

    const lists = { 11: 'Newsletter', 12: 'Weekly tips', 13: 'New arrivals', 14: 'B2B customers' };
    sql(`INSERT IGNORE INTO activecampaign_remote_metadata (connection_id, kind, remote_id, name, status, refreshed_at) VALUES ${
        Object.entries(lists).map(([id, name]) => `(${hex}, 'list', '${id}', '${name}', NULL, NOW(3))`).join(', ')}`);

    const mappings = [
        { audience: 'newsletter', listId: '11', listName: 'Newsletter', requiresConsent: true, position: 0 },
        { audience: 'customer', listId: '12', listName: 'Weekly tips', requiresConsent: true, customerManageable: true, offerAtSignup: true, position: 1 },
        { audience: 'customer', listId: '13', listName: 'New arrivals', requiresConsent: true, customerManageable: true, position: 2 },
    ];
    for (const mapping of mappings) {
        await api.post('/api/activecampaign-list-mapping', { connectionId: connection.id, active: true, ...mapping });
    }

    // Reports: campaigns, automations and goals as the snapshot task stores them
    const day = (offset) => `DATE_SUB(NOW(3), INTERVAL ${offset} DAY)`;
    const campaigns = [
        ['101', 'Spring sale', 3, 12480, 5120, 1210, 41, 22],
        ['102', 'New arrivals April', 10, 11902, 4410, 870, 35, 18],
        ['103', 'Weekly tips #14', 17, 9870, 4102, 655, 22, 9],
        ['104', 'Back in stock', 24, 4310, 2210, 540, 8, 4],
        ['105', 'Customer survey', 31, 12011, 3920, 402, 51, 25],
    ];
    sql(`INSERT IGNORE INTO activecampaign_report_snapshot (connection_id, kind, remote_id, period, name, status, sent_at, metrics, fetched_at) VALUES ${
        campaigns.map(([id, name, ago, sent, opens, clicks, unsubscribes, bounces]) => `(${hex}, 'campaign', '${id}', '', '${name}', '5', ${day(ago)}, '${JSON.stringify({
            type: 'single', sent, opens: Math.round(opens * 1.4), uniqueOpens: opens, clicks: Math.round(clicks * 1.3), uniqueClicks: clicks, unsubscribes, hardBounces: Math.round(bounces / 3), softBounces: bounces,
        })}', NOW(3))`).join(', ')}`);
    const automations = [['201', 'Welcome series', 1, 1840, 1622], ['202', 'Abandoned cart', 1, 932, 870], ['203', 'Win-back', 0, 410, 410]];
    sql(`INSERT IGNORE INTO activecampaign_report_snapshot (connection_id, kind, remote_id, period, name, status, metrics, fetched_at) VALUES ${
        automations.map(([id, name, status, entered, exited]) => `(${hex}, 'automation', '${id}', '', '${name}', '${status}', '${JSON.stringify({ entered, exited })}', NOW(3))`).join(', ')}`);
    sql(`INSERT IGNORE INTO activecampaign_report_state (connection_id, kind, status, fetched_at, updated_at) VALUES ${
        ['campaign', 'automation', 'goal', 'conversion', 'revenue'].map((kind) => `(${hex}, '${kind}', 'ok', NOW(3), NOW(3))`).join(', ')}`);

    // Flow with ActiveCampaign actions and a rule with ActiveCampaign conditions
    demo.flowId = uuid();
    await api.post('/api/flow', {
        id: demo.flowId,
        name: 'First order: tag and welcome automation',
        eventName: 'checkout.order.placed',
        priority: 1,
        active: true,
        sequences: [
            { actionName: 'action.mvx_active_campaign.add_tag', config: { tags: ['customer', 'first-order'] }, position: 1, displayGroup: 1, trueCase: false },
            { actionName: 'action.mvx_active_campaign.subscribe_list', config: { connectionId: connection.id, listId: '12' }, position: 2, displayGroup: 1, trueCase: false },
        ],
    }).catch(() => { demo.flowId = null; });
    demo.ruleId = uuid();
    await api.post('/api/rule', {
        id: demo.ruleId,
        name: 'ActiveCampaign VIP customers',
        priority: 100,
        conditions: [{
            type: 'orContainer',
            children: [{
                type: 'andContainer',
                children: [
                    { type: 'mvxAcCustomerTag', value: { operator: '=', tagNames: ['vip'] } },
                    { type: 'mvxAcCustomerBounced', value: { isBounced: false, bounceType: 'any' } },
                ],
            }],
        }],
    }).catch(() => { demo.ruleId = null; });

    // Landing page with a native ActiveCampaign form
    const config = {
        connectionId: connection.id,
        fields: [
            { target: 'email', label: 'E-mail address', required: true, width: 'half' },
            { target: 'firstName', label: 'First name', required: false, width: 'half' },
        ],
        listId: '11',
        consent: true,
        title: 'Get 10 % off your first order',
        description: 'Subscribe to our newsletter: new arrivals, tips and exclusive offers.',
        submitLabel: 'Subscribe',
    };
    demo.cmsPageId = uuid();
    demo.landingUrl = `newsletter-${demo.cmsPageId.slice(0, 8)}`;
    await api.post('/api/_action/sync', [
        {
            action: 'upsert',
            entity: 'cms_page',
            payload: [{
                id: demo.cmsPageId,
                name: 'Newsletter landing page',
                type: 'landingpage',
                sections: [{
                    position: 0,
                    type: 'default',
                    blocks: [{
                        position: 0,
                        type: 'mvx-ac-form',
                        sectionPosition: 'main',
                        slots: [{ type: 'mvx-ac-form', slot: 'content', config: Object.fromEntries(Object.entries(config).map(([key, value]) => [key, { source: 'static', value }])) }],
                    }],
                }],
            }],
        },
        {
            action: 'upsert',
            entity: 'landing_page',
            payload: [{ id: uuid(), name: 'Newsletter', url: demo.landingUrl, active: true, cmsPageId: demo.cmsPageId, salesChannels: [{ id: salesChannelId }] }],
        },
    ]);

    demo.locales = {};
    for (const [key, code] of Object.entries(LOCALES)) {
        const result = await api.post('/api/search/locale', { filter: [{ type: 'equals', field: 'code', value: code }], limit: 1 });
        demo.locales[key] = result.data[0].id;
    }
    await api.dispose();
}

/** Registers a customer in the storefront (for the newsletter topics page). */
async function storefrontCustomer(page) {
    await stubActiveCampaignScripts(page);
    const email = `anna.schmidt.${Date.now()}@example.com`;
    await page.goto('/account/login');
    await page.getByRole('button', { name: /Accept all|Only technically required/ }).first().click().catch(() => {});
    const form = page.locator('form.register-form');
    await form.getByRole('textbox', { name: 'First name' }).fill('Anna');
    await form.getByRole('textbox', { name: 'Last name' }).fill('Schmidt');
    await form.getByRole('textbox', { name: 'Email address' }).fill(email);
    await form.getByRole('textbox', { name: 'Password' }).fill('shopware-demo');
    await form.getByRole('textbox', { name: 'Street address' }).fill('Hauptstraße 1');
    await form.getByRole('textbox', { name: 'Postal code' }).fill('10115');
    await form.getByRole('textbox', { name: 'City' }).fill('Berlin');
    await form.getByRole('combobox', { name: 'Country' }).selectOption({ label: 'Germany' });
    await form.getByRole('button', { name: 'Register' }).click();
    await expect(page).toHaveURL(/\/account$/);
}

async function settle(page) {
    await page.addStyleTag({ content: '.sw-notifications, .mt-toast-notification-wrapper, .sw-notification-center__context-button { visibility: hidden !important; }' }).catch(() => {});
    await expect(page.locator('.sw-loader, .mt-loader, .sw-skeleton')).toHaveCount(0, { timeout: 30_000 }).catch(() => {});
    await page.waitForTimeout(1500);
}

test('store screenshots', async ({ browser }) => {
    await seed();

    const storefront = await browser.newPage();
    await storefrontCustomer(storefront);
    const shots = [];
    const failed = [];
    const shoot = async (page, locale, name, action) => {
        try {
            await action();
            await settle(page);
            mkdirSync(`${OUT}/${locale}`, { recursive: true });
            await page.screenshot({ path: `${OUT}/${locale}/${name}.png` });
            shots.push(`${locale}/${name}`);
        } catch (error) {
            failed.push(`${locale}/${name}: ${String(error).split('\n')[0]}`);
        }
    };

    // Storefront (English sales channel)
    await shoot(storefront, 'en', '04-storefront-newsletter-topics', async () => {
        await storefront.goto('/account/mvx-active-campaign/preferences');
        await storefront.getByRole('checkbox', { name: /Weekly tips/ }).check();
        await storefront.getByRole('button', { name: 'Save' }).click();
        await expect(storefront.getByRole('checkbox', { name: /Weekly tips/ })).toBeChecked();
    });
    await shoot(storefront, 'en', '09-storefront-cms-form', async () => {
        await storefront.goto('/account/logout').catch(() => {});
        await storefront.goto(`/${demo.landingUrl}`);
        await expect(storefront.locator('.mvx-ac-form, form[action*="mvx-active-campaign"]').first()).toBeVisible();
    });
    await storefront.close();

    // Let the worker sync the new customer, so the dashboard and sync records have data
    const api = await adminApi();
    await api.post('/api/_action/mvx-active-campaign/resync', { connectionId: demo.connectionId }).catch(() => {});

    for (const [locale, localeId] of Object.entries(demo.locales)) {
        setAdminLocale(localeId);
        const context = await browser.newContext({ viewport: { width: 1920, height: 1080 }, deviceScaleFactor: 1, locale: 'en-GB' });
        const page = await context.newPage();
        await adminLogin(page);
        const admin = (path) => page.goto(`/admin#${path}`);
        const detail = `/mvx/active/campaign/connection/detail/${demo.connectionId}`;

        await shoot(page, locale, '01-connection', () => admin(detail));
        await shoot(page, locale, '02-field-mapping', () => admin(`${detail}/fields`));
        await shoot(page, locale, '03-list-mappings', () => admin(`${detail}/lists`));
        await shoot(page, locale, '05-dashboard', () => admin('/mvx/active/campaign/dashboard'));
        await shoot(page, locale, '06-sync-records', () => admin('/mvx/active/campaign/sync-records'));
        await shoot(page, locale, '07-reports', () => admin('/mvx/active/campaign/reports'));
        if (demo.flowId) {
            await shoot(page, locale, '08-flow-builder', () => admin(`/sw/flow/detail/${demo.flowId}/flow`));
        }
        if (demo.ruleId) {
            await shoot(page, locale, '10-rule-builder', () => admin(`/sw/settings/rule/detail/${demo.ruleId}/base`));
        }
        await shoot(page, locale, '11-cms-form-element', () => admin(`/sw/cms/detail/${demo.cmsPageId}`));
        await context.close();
    }
    setAdminLocale(demo.locales.en);
    await api.dispose();

    console.log(`Screenshots in ${OUT}:\n  ${shots.join('\n  ')}`);
    if (failed.length) {
        console.log(`Not taken:\n  ${failed.join('\n  ')}`);
    }
    expect(shots.length).toBeGreaterThanOrEqual(6);
});
