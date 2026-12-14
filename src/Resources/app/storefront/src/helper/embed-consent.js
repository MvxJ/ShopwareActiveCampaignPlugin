/**
 * Consent gate of embedded ActiveCampaign forms: the cookie "mvx-active-campaign-forms" of the
 * cookie group "ActiveCampaign" (set by Shopware's cookie manager).
 */
export const EMBED_COOKIE = 'mvx-active-campaign-forms';

/**
 * @param {string} cookieString document.cookie
 * @returns {boolean}
 */
export function hasEmbedConsent(cookieString) {
    return String(cookieString || '')
        .split(';')
        .some((part) => part.trim() === `${EMBED_COOKIE}=1`);
}

/**
 * Cookie string that stores (granted) or removes (revoked) the forms consent (30 days).
 *
 * @param {boolean} granted
 * @param {boolean} secure
 * @returns {string}
 */
export function embedConsentCookieString(granted, secure) {
    return `${EMBED_COOKIE}=${granted ? '1' : ''}; path=/; max-age=${granted ? 30 * 86400 : 0}; SameSite=Lax${secure ? '; Secure' : ''}`;
}

/**
 * Consent from the detail of Shopware's "CookieConfiguration_Update" event ({cookie: bool}).
 *
 * @param {unknown} detail
 * @returns {boolean|null} null when the event is not about the forms cookie
 */
export function embedConsentFromCookieUpdate(detail) {
    if (!detail || typeof detail !== 'object' || !Object.prototype.hasOwnProperty.call(detail, EMBED_COOKIE)) {
        return null;
    }

    return detail[EMBED_COOKIE] === true;
}

/**
 * Injects each script URL at most once per page. Only https URLs on activehosted.com are loaded.
 *
 * @param {Document} doc
 */
export function createScriptLoader(doc) {
    const loaded = new Set();

    return {
        /**
         * @param {string} url
         * @returns {boolean} true when a script tag was added
         */
        load(url) {
            if (loaded.has(url) || !/^https:\/\/[a-z0-9-]+\.activehosted\.com\//.test(String(url))) {
                return false;
            }
            loaded.add(url);
            const script = doc.createElement('script');
            script.src = url;
            script.async = true;
            script.charset = 'utf-8';
            doc.body.appendChild(script);

            return true;
        },
        isLoaded: (url) => loaded.has(url),
    };
}
