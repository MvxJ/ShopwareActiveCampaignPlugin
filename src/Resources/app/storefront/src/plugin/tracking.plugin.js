import {
    consentCookieString,
    consentFromBridgeEvent,
    consentFromCookieUpdate,
    createConsentState,
    hasConsentCookie,
} from '../helper/consent-state';
import { acCookieNames, expiredCookieStrings } from '../helper/ac-cookies';
import { normalizeEventName, parseOptions } from '../helper/options';

const COOKIE_CONFIGURATION_UPDATE = 'CookieConfiguration_Update';
const BRIDGE_EVENT = 'mvx-active-campaign:consent';
const PRISM_URL = 'https://prism.app-us1.com/prism.js';
const QUEUE = 'pgo';
const IDENTIFY_TIMEOUT_MS = 1500;

/**
 * Site and event tracking. Nothing happens before the visitor's consent: no tracking queue, no
 * script tag and no request. On consent (page load with the cookie, Shopware's cookie manager or a
 * CMP through the bridge event, no reload needed) the page beacon is sent and, with site tracking
 * on, the ActiveCampaign script is loaded once. A revoke stops every further call, switches the
 * loaded script to "track nothing" (setTrackByDefault false) and removes its cookies.
 */
export default class MvxActiveCampaignTrackingPlugin extends window.PluginBaseClass {
    static options = {};

    init() {
        this.config = parseOptions(this.options);
        this.consent = createConsentState(hasConsentCookie(document.cookie));

        document.$emitter.subscribe(COOKIE_CONFIGURATION_UPDATE, (event) => this.onConsent(consentFromCookieUpdate(event.detail), false));
        window.addEventListener(BRIDGE_EVENT, (event) => this.onConsent(consentFromBridgeEvent(event.detail), true));
        document.addEventListener('click', (event) => this.onClick(event));
        window.MvxActiveCampaign = Object.assign(window.MvxActiveCampaign || {}, {
            track: (name, data) => this.track(name, data),
        });

        if (this.consent.start() === 'start') {
            this.start();
        }
    }

    /**
     * @param {boolean|null} granted
     * @param {boolean} fromBridge the CMP decided: store the decision in the cookie the server reads
     */
    onConsent(granted, fromBridge) {
        if (granted === null) {
            return;
        }
        if (fromBridge) {
            document.cookie = consentCookieString(granted, window.location.protocol === 'https:');
        }
        const action = this.consent.update(granted);
        if (action === 'start') {
            this.start();
        } else if (action === 'revoke') {
            this.revoke();
        }
    }

    revoke() {
        const queue = window[QUEUE];
        if (queue && queue.mvxLoaded) {
            queue('setTrackByDefault', false);
        }
        expiredCookieStrings(acCookieNames(this.config.accountId), window.location.hostname).forEach((cookie) => {
            document.cookie = cookie;
        });
    }

    start() {
        this.identify().then((email) => {
            if (this.config.site && this.consent.isGranted()) {
                this.loadSiteTracking(email);
            }
        });
    }

    /**
     * Sends the page beacon (server side events of a logged-in customer) and returns the
     * customer's e-mail for site tracking, or null. The answer is never cached.
     *
     * @returns {Promise<string|null>}
     */
    identify() {
        if (this.config.pageUrl === '') {
            return Promise.resolve(null);
        }
        const controller = typeof AbortController === 'function' ? new AbortController() : null;
        const timeout = window.setTimeout(() => controller && controller.abort(), IDENTIFY_TIMEOUT_MS);

        return this.post(this.config.pageUrl, { page: this.config.events ? this.config.page : null }, controller)
            .then((body) => (body && typeof body.email === 'string' ? body.email : null))
            .catch(() => null)
            .finally(() => window.clearTimeout(timeout));
    }

    /**
     * @param {string|null} email
     */
    loadSiteTracking(email) {
        if (window[QUEUE] && window[QUEUE].mvxLoaded) {
            return;
        }
        window.visitorGlobalObjectAlias = QUEUE;
        const queue = window[QUEUE] || function () {
            (queue.q = queue.q || []).push(arguments);
        };
        queue.l = Date.now();
        queue.mvxLoaded = true;
        window[QUEUE] = queue;

        queue('setAccount', this.config.accountId);
        queue('setTrackByDefault', true);
        if (email) {
            queue('setEmail', email);
        }
        queue('process');

        const script = document.createElement('script');
        script.src = PRISM_URL;
        script.async = true;
        document.head.appendChild(script);
    }

    /**
     * Custom event (allowlisted per connection, checked again by the server).
     *
     * @param {string} name
     * @param {string|undefined} data
     */
    track(name, data) {
        const event = normalizeEventName(name);
        if (event === null || !this.config.events || this.config.eventUrl === '' || !this.consent.isGranted()) {
            return Promise.resolve(false);
        }

        return this.post(this.config.eventUrl, { name: event, data: typeof data === 'string' ? data.slice(0, 255) : null }, null)
            .then(() => true)
            .catch(() => false);
    }

    onClick(event) {
        const target = event.target instanceof Element ? event.target.closest('[data-mvx-active-campaign-event]') : null;
        if (target !== null) {
            this.track(target.getAttribute('data-mvx-active-campaign-event'), target.getAttribute('data-mvx-active-campaign-event-data') || undefined);
        }
    }

    /**
     * @param {string} url
     * @param {object} body
     * @param {AbortController|null} controller
     * @returns {Promise<object|null>}
     */
    post(url, body, controller) {
        return window.fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(body),
            signal: controller ? controller.signal : undefined,
        }).then((response) => (response.ok ? response.json() : null));
    }
}
