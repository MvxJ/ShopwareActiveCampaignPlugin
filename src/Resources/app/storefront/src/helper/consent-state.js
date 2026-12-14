/**
 * Tracking consent of the visitor. The cookie is set by Shopware's cookie manager (group
 * "ActiveCampaign") or by the CMP bridge; the server reads the same cookie, so the browser and
 * the server always agree about the consent.
 */
export const CONSENT_COOKIE = 'mvx-active-campaign-tracking';
export const CONSENT_COOKIE_DAYS = 30;

/**
 * @param {string} cookieString document.cookie
 * @returns {boolean}
 */
export function hasConsentCookie(cookieString) {
    return String(cookieString || '')
        .split(';')
        .some((part) => part.trim() === `${CONSENT_COOKIE}=1`);
}

/**
 * Cookie string that stores (granted) or removes (revoked) the consent.
 *
 * @param {boolean} granted
 * @param {boolean} secure
 * @returns {string}
 */
export function consentCookieString(granted, secure) {
    const maxAge = granted ? CONSENT_COOKIE_DAYS * 86400 : 0;

    return `${CONSENT_COOKIE}=${granted ? '1' : ''}; path=/; max-age=${maxAge}; SameSite=Lax${secure ? '; Secure' : ''}`;
}

/**
 * Consent value from the detail of Shopware's "CookieConfiguration_Update" event ({cookie: bool}).
 *
 * @param {unknown} detail
 * @returns {boolean|null} null when the event is not about the tracking cookie
 */
export function consentFromCookieUpdate(detail) {
    if (!detail || typeof detail !== 'object' || !Object.prototype.hasOwnProperty.call(detail, CONSENT_COOKIE)) {
        return null;
    }

    return detail[CONSENT_COOKIE] === true;
}

/**
 * Consent value from the detail of the CMP bridge event "mvx-active-campaign:consent" ({granted: bool}).
 *
 * @param {unknown} detail
 * @returns {boolean|null} null for an invalid detail
 */
export function consentFromBridgeEvent(detail) {
    if (!detail || typeof detail !== 'object' || typeof detail.granted !== 'boolean') {
        return null;
    }

    return detail.granted;
}

/**
 * Forms consent from the CMP bridge event ({granted?: bool, forms?: bool}); a CMP can grant the
 * embedded forms entry of the cookie group with the same event.
 *
 * @param {unknown} detail
 * @returns {boolean|null} null when the event says nothing about forms
 */
export function formsFromBridgeEvent(detail) {
    if (!detail || typeof detail !== 'object' || typeof detail.forms !== 'boolean') {
        return null;
    }

    return detail.forms;
}

/**
 * Small state machine: "start" fires once on the first grant (the tracking script can not be
 * unloaded), "revoke" stops every further call.
 *
 * @param {boolean} initiallyGranted
 */
export function createConsentState(initiallyGranted) {
    let granted = initiallyGranted === true;
    let started = false;

    return {
        isGranted: () => granted,
        isStarted: () => started,
        /**
         * @param {boolean} value
         * @returns {'start'|'grant'|'revoke'|'none'} what the caller has to do
         */
        update(value) {
            if (value === granted) {
                return granted && !started ? this.start() : 'none';
            }
            granted = value;
            if (!granted) {
                return 'revoke';
            }

            return started ? 'grant' : this.start();
        },
        start() {
            if (!granted || started) {
                return 'none';
            }
            started = true;

            return 'start';
        },
    };
}
