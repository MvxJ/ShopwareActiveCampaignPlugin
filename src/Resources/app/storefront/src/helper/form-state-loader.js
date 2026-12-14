import { parseState } from './form-state';

const requests = {};

/**
 * Loads the private form state once per page for all form elements (never cached by the server).
 *
 * @param {string} url
 * @returns {Promise<{loggedIn: boolean, prefill: object, subscribedLists: number[], newsletter: boolean}>}
 */
export function loadFormState(url) {
    if (!url) {
        return Promise.resolve(parseState(null));
    }
    if (!requests[url]) {
        requests[url] = fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : null))
            .catch(() => null)
            .then(parseState);
    }

    return requests[url];
}
