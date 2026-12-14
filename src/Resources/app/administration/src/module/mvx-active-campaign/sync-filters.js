// Filters of the sync records and log grids as Admin API criteria filters (plain objects, the format
// Shopware.Data.Criteria serialises). Pure functions so they can be tested with node --test.

function equals(field, value) {
    return { type: 'equals', field, value };
}

function range(field, from, to) {
    const parameters = {};
    if (from) {
        parameters.gte = from;
    }
    if (to) {
        parameters.lte = to;
    }

    return { type: 'range', field, parameters };
}

export function syncRecordFilters(filter = {}) {
    const filters = [];
    ['connectionId', 'remoteType', 'entityName', 'status'].forEach((field) => {
        if (filter[field]) {
            filters.push(equals(field, filter[field]));
        }
    });
    if (filter.givenUp) {
        filters.push(equals('status', 'failed'), equals('nextAttemptAt', null));
    }
    if (filter.errorCode) {
        filters.push({ type: 'contains', field: 'lastErrorCode', value: filter.errorCode });
    }
    if (filter.from || filter.to) {
        filters.push(range('updatedAt', filter.from, filter.to));
    }

    return filters;
}

export function logFilters(filter = {}) {
    const filters = [];
    ['connectionId', 'level', 'category'].forEach((field) => {
        if (filter[field]) {
            filters.push(equals(field, filter[field]));
        }
    });
    if (filter.from || filter.to) {
        filters.push(range('createdAt', filter.from, filter.to));
    }
    if (filter.term) {
        filters.push({
            type: 'multi',
            operator: 'OR',
            queries: [
                { type: 'contains', field: 'message', value: filter.term },
                { type: 'contains', field: 'code', value: filter.term },
            ],
        });
    }

    return filters;
}
