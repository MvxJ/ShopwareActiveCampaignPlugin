/**
 * Pure helpers of the ActiveCampaign form elements (visibility, error pointers, state), shared by
 * the storefront plugins and the node tests.
 */
export const VISIBILITIES = ['all', 'guests', 'notSubscribed'];

/**
 * Normalizes the private form state ({loggedIn, prefill, subscribedLists, newsletter}).
 *
 * @param {unknown} raw
 * @returns {{loggedIn: boolean, prefill: object, subscribedLists: number[], newsletter: boolean}}
 */
export function parseState(raw) {
    const state = raw && typeof raw === 'object' ? raw : {};

    return {
        loggedIn: state.loggedIn === true,
        prefill: state.prefill && typeof state.prefill === 'object' ? state.prefill : {},
        subscribedLists: Array.isArray(state.subscribedLists) ? state.subscribedLists.map(Number).filter((id) => id > 0) : [],
        newsletter: state.newsletter === true,
    };
}

/**
 * Whether the element is shown to the visitor. "notSubscribed" uses the shop's knowledge: the
 * element's list among the confirmed form sign-ups, else (no list, e.g. embedded forms) the
 * newsletter status.
 *
 * @param {string} visibility
 * @param {{loggedIn: boolean, subscribedLists: number[], newsletter: boolean}} state
 * @param {number|null} listId
 * @returns {boolean}
 */
export function isVisible(visibility, state, listId) {
    if (visibility === 'guests') {
        return !state.loggedIn;
    }
    if (visibility === 'notSubscribed') {
        if (!state.loggedIn) {
            return true;
        }

        return listId ? !state.subscribedLists.includes(Number(listId)) : !state.newsletter;
    }

    return true;
}

/**
 * Field target of a violation pointer: "/fields/email" → "email", "/consent" → "consent".
 *
 * @param {unknown} pointer
 * @returns {string|null}
 */
export function targetFromPointer(pointer) {
    if (typeof pointer !== 'string') {
        return null;
    }
    if (pointer === '/consent') {
        return 'consent';
    }
    const match = /^\/fields\/(.+)$/.exec(pointer);

    return match ? match[1] : null;
}

/**
 * Groups the errors of a 400 answer by field target (first message per field); errors without a
 * known field go to "form".
 *
 * @param {unknown} errors
 * @param {string[]} targets targets rendered in the form
 * @returns {{fields: Object<string, string>, form: string[]}}
 */
export function groupErrors(errors, targets) {
    const result = { fields: {}, form: [] };
    (Array.isArray(errors) ? errors : []).forEach((error) => {
        const message = error && typeof error.message === 'string' ? error.message : '';
        const target = targetFromPointer(error && error.pointer);
        if (target !== null && targets.includes(target)) {
            if (!(target in result.fields)) {
                result.fields[target] = message;
            }

            return;
        }
        result.form.push(message);
    });

    return result;
}

/**
 * Prefill values for empty standard fields of a logged-in customer.
 *
 * @param {{loggedIn: boolean, prefill: object}} state
 * @returns {Object<string, string>}
 */
export function prefillValues(state) {
    if (!state.loggedIn) {
        return {};
    }
    const values = {};
    ['email', 'firstName', 'lastName'].forEach((target) => {
        if (typeof state.prefill[target] === 'string' && state.prefill[target] !== '') {
            values[target] = state.prefill[target];
        }
    });

    return values;
}
