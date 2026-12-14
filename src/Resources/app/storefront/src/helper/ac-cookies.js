/**
 * Cookies set by the ActiveCampaign site tracking script (prism.js). They are removed when the
 * visitor revokes the tracking consent.
 *
 * @todo sandbox: names checked against the public tracking code only (prism_<account id>,
 *       ac_enable_tracking); verify on a live account.
 */

/**
 * @param {string} accountId tracking account id (actid)
 * @returns {string[]}
 */
export function acCookieNames(accountId) {
    const names = ['ac_enable_tracking'];
    if (/^[0-9]+$/.test(String(accountId || ''))) {
        names.unshift(`prism_${accountId}`);
    }

    return names;
}

/**
 * Domains a cookie may have been set for: the host and every parent domain with a dot prefix
 * (prism.js sets its cookies on the top domain), without bare top level domains.
 *
 * @param {string} hostname
 * @returns {string[]}
 */
export function cookieDomains(hostname) {
    const host = String(hostname || '').toLowerCase();
    if (host === '' || /^[0-9.]+$/.test(host) || !host.includes('.')) {
        return [''];
    }
    const parts = host.split('.');
    const domains = [''];
    for (let i = 0; i < parts.length - 1; i += 1) {
        domains.push(`.${parts.slice(i).join('.')}`);
    }

    return domains;
}

/**
 * Cookie strings that expire the given cookies on every possible domain.
 *
 * @param {string[]} names
 * @param {string} hostname
 * @returns {string[]}
 */
export function expiredCookieStrings(names, hostname) {
    const strings = [];
    names.forEach((name) => {
        cookieDomains(hostname).forEach((domain) => {
            strings.push(`${name}=; path=/; max-age=0; expires=Thu, 01 Jan 1970 00:00:00 GMT${domain ? `; domain=${domain}` : ''}`);
        });
    });

    return strings;
}
