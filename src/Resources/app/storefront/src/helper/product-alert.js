/**
 * Pure helpers of the "notify me" form (shared by the storefront plugin and the node tests).
 */
const FIELD_ERRORS = {
    MVX_ACTIVE_CAMPAIGN__PRODUCT_ALERT_INVALID_EMAIL: 'email',
    MVX_ACTIVE_CAMPAIGN__PRODUCT_ALERT_CONSENT_REQUIRED: 'consent',
};

/**
 * Logged-in customers subscribe with their account e-mail: the field is hidden and filled.
 *
 * @param {{loggedIn: boolean, prefill: object}} state
 * @returns {{showEmail: boolean, email: string}}
 */
export function emailField(state) {
    const loggedIn = Boolean(state && state.loggedIn);
    const email = loggedIn && state.prefill && typeof state.prefill.email === 'string' ? state.prefill.email : '';

    return { showEmail: !loggedIn || email === '', email };
}

/**
 * What to show for a response of the subscribe route.
 *
 * @param {number} status HTTP status
 * @param {unknown} body
 * @param {string} general fallback message
 * @returns {{kind: 'success'|'field'|'error'|'captcha', message: string, field?: string, html?: string}}
 */
export function responseView(status, body, general) {
    if (Array.isArray(body)) {
        // a failed captcha answers with Shopware's alert list
        return { kind: 'captcha', message: '', html: body.map((item) => (item && item.alert) || '').join('') };
    }
    const message = body && typeof body.message === 'string' && body.message !== '' ? body.message : general;
    if (status === 200 && body && (body.status === 'active' || body.status === 'pending_confirmation')) {
        return { kind: 'success', message };
    }
    const field = body && FIELD_ERRORS[body.code];
    if (field) {
        return { kind: 'field', message, field };
    }

    return { kind: 'error', message };
}
