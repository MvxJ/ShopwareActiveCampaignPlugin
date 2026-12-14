const PAGE_TYPES = ['product', 'category', 'search'];
const EVENT_NAME = /^[a-z0-9_]{1,32}$/;
const ACCOUNT_ID = /^[0-9]{1,20}$/;

/**
 * Normalizes the options rendered by the server (no personal data, safe in the HTTP cache).
 *
 * @param {unknown} raw
 * @returns {{accountId: string|null, site: boolean, events: boolean, pageUrl: string, eventUrl: string, page: object|null}}
 */
export function parseOptions(raw) {
    const options = raw && typeof raw === 'object' ? raw : {};
    const accountId = typeof options.accountId === 'string' && ACCOUNT_ID.test(options.accountId) ? options.accountId : null;

    return {
        accountId,
        site: options.site === true && accountId !== null,
        events: options.events === true,
        pageUrl: typeof options.pageUrl === 'string' ? options.pageUrl : '',
        eventUrl: typeof options.eventUrl === 'string' ? options.eventUrl : '',
        page: parsePage(options.page),
    };
}

/**
 * @param {unknown} page
 * @returns {{type: string, id?: string, term?: string}|null}
 */
export function parsePage(page) {
    if (!page || typeof page !== 'object' || !PAGE_TYPES.includes(page.type)) {
        return null;
    }
    if (page.type === 'search') {
        const term = typeof page.term === 'string' ? page.term.trim().slice(0, 255) : '';

        return term === '' ? null : { type: 'search', term };
    }

    return typeof page.id === 'string' && /^[0-9a-f]{32}$/i.test(page.id) ? { type: page.type, id: page.id.toLowerCase() } : null;
}

/**
 * @param {unknown} name
 * @returns {string|null} normalized custom event name, null when invalid
 */
export function normalizeEventName(name) {
    if (typeof name !== 'string') {
        return null;
    }
    const normalized = name.trim().toLowerCase();

    return EVENT_NAME.test(normalized) ? normalized : null;
}
