import { formsFromBridgeEvent } from '../helper/consent-state';
import { createScriptLoader, embedConsentCookieString, embedConsentFromCookieUpdate, hasEmbedConsent } from '../helper/embed-consent';
import { isVisible } from '../helper/form-state';
import { loadFormState } from '../helper/form-state-loader';

const COOKIE_CONFIGURATION_UPDATE = 'CookieConfiguration_Update';
const BRIDGE_EVENT = 'mvx-active-campaign:consent';
const loader = createScriptLoader(document);

/**
 * Embedded ActiveCampaign form. Before the visitor allows the cookie "ActiveCampaign forms" only a
 * placeholder is shown and no request goes to ActiveCampaign. On consent (page load or the cookie
 * manager, no reload) the embed script is added once. A revoke takes effect on the next page load.
 */
export default class MvxActiveCampaignEmbedPlugin extends window.PluginBaseClass {
    static options = {
        scriptUrl: '',
        stateUrl: '',
        visibility: 'all',
    };

    init() {
        this.placeholder = this.el.querySelector('[data-mvx-ac-embed-placeholder]');
        const allow = this.el.querySelector('[data-mvx-ac-embed-allow]');
        if (allow) {
            allow.addEventListener('click', () => this.openCookieSettings());
        }

        document.$emitter.subscribe(COOKIE_CONFIGURATION_UPDATE, (event) => {
            if (embedConsentFromCookieUpdate(event.detail) === true) {
                this.load();
            }
        });
        // other consent tools: {forms: bool} in the bridge event sets the same cookie
        window.addEventListener(BRIDGE_EVENT, (event) => {
            const forms = formsFromBridgeEvent(event.detail);
            if (forms === null) {
                return;
            }
            document.cookie = embedConsentCookieString(forms, window.location.protocol === 'https:');
            if (forms) {
                this.load();
            }
        });

        if (this.options.visibility !== 'all') {
            loadFormState(this.options.stateUrl).then((state) => {
                this.el.hidden = !isVisible(this.options.visibility, state, null);
                if (!this.el.hidden && hasEmbedConsent(document.cookie)) {
                    this.load();
                }
            });

            return;
        }

        if (hasEmbedConsent(document.cookie)) {
            this.load();
        }
    }

    load() {
        if (this.el.hidden) {
            return;
        }
        if (this.placeholder) {
            this.placeholder.hidden = true;
        }
        loader.load(this.options.scriptUrl);
    }

    openCookieSettings() {
        const instances = window.PluginManager.getPluginInstances('CookieConfiguration');
        if (instances && instances[0] && typeof instances[0].openOffCanvas === 'function') {
            instances[0].openOffCanvas();
        }
    }
}
