// Sync status helpers shared by the dashboard, the sync records grid, the customer and order tabs and
// the grid columns. Pure functions (no Shopware globals) so they can be tested with node --test.

export const STATUSES = ['synced', 'pending', 'failed', 'skipped'];

// Higher is worse: one failed remote type makes the whole record "failed".
const SEVERITY = { synced: 0, skipped: 1, pending: 2, failed: 3 };

export const REMOTE_TYPES = ['contact', 'ecom_customer', 'ecom_order', 'product', 'account', 'deal', 'custom_object'];

export function worstStatus(states) {
    let worst = null;
    (Array.isArray(states) ? states : []).forEach((state) => {
        const status = state && state.status;
        if (!(status in SEVERITY)) {
            return;
        }
        if (worst === null || SEVERITY[status] > SEVERITY[worst]) {
            worst = status;
        }
    });

    return worst;
}

export function isGivenUp(state) {
    return !!state && state.status === 'failed' && !state.nextAttemptAt;
}

// sw-label variants
export function badgeVariant(status, givenUp = false) {
    if (status === 'failed') {
        return givenUp ? 'danger' : 'warning';
    }

    return { synced: 'success', pending: 'info', skipped: 'neutral' }[status] || 'neutral';
}

export function connectionVariant(status, active = true) {
    if (!active) {
        return 'neutral';
    }

    return { ok: 'success', untested: 'info', unreachable: 'warning', invalid_credentials: 'danger', credentials_unreadable: 'danger' }[status] || 'neutral';
}

// Sum of the counts of all remote types of a dashboard connection.
export function totals(types) {
    const result = { synced: 0, pending: 0, failed: 0, skipped: 0, givenUp: 0 };
    Object.values(types || {}).forEach((type) => {
        STATUSES.forEach((status) => {
            result[status] += Number((type.counts || {})[status] || 0);
        });
        result.givenUp += Number(type.givenUp || 0);
    });

    return result;
}

// Administration route of the Shopware record behind a sync state row.
export function recordRoute(entityName, entityId) {
    const routes = {
        customer: 'sw.customer.detail',
        order: 'sw.order.detail',
        product: 'sw.product.detail',
    };
    if (!entityId || !routes[entityName]) {
        return null;
    }

    return { name: routes[entityName], params: { id: entityId } };
}
