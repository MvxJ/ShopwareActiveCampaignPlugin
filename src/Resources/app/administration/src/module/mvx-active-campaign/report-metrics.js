// Report helpers of the reports page and the dashboard widget. Pure functions (no Shopware globals)
// so they can be tested with node --test.

export const RANGE_PRESETS = [7, 30, 90, 365];

export const REVENUE_PERIODS = ['7d', '30d', '90d', '365d'];

// Share of part in total in percent (one decimal); null when the total is zero.
export function rate(part, total) {
    const whole = Number(total) || 0;
    if (whole <= 0) {
        return null;
    }

    return Math.round(((Number(part) || 0) / whole) * 1000) / 10;
}

export function campaignRow(row) {
    const sent = row.sent || 0;

    return {
        ...row,
        openRate: rate(row.uniqueOpens, sent),
        clickRate: rate(row.uniqueClicks, sent),
        unsubscribeRate: rate(row.unsubscribes, sent),
        bounces: (row.hardBounces || 0) + (row.softBounces || 0),
    };
}

export function automationRow(row) {
    return { ...row, active: Math.max(0, (row.entered || 0) - (row.exited || 0)) };
}

export function goalRow(row) {
    return { ...row, rate: rate(row.completed, row.entered) };
}

// Minor units (cents) to a decimal amount.
export function fromMinorUnits(value) {
    return (Number(value) || 0) / 100;
}

function isoDate(date) {
    return date.toISOString().slice(0, 10);
}

// Inclusive range of the last `days` days ending today (UTC), as Y-m-d strings.
export function presetRange(days, today = new Date()) {
    const end = new Date(Date.UTC(today.getUTCFullYear(), today.getUTCMonth(), today.getUTCDate()));
    const start = new Date(end.getTime() - (days - 1) * 86400000);

    return { from: isoDate(start), to: isoDate(end) };
}

// Revenue period of the snapshot closest to the length of the range (in days).
export function closestRevenuePeriod(from, to) {
    const days = Math.round((Date.parse(to) - Date.parse(from)) / 86400000) + 1;
    let best = REVENUE_PERIODS[0];
    REVENUE_PERIODS.forEach((period) => {
        if (Math.abs(parseInt(period, 10) - days) < Math.abs(parseInt(best, 10) - days)) {
            best = period;
        }
    });

    return best;
}

// Campaign id of an attribution code, e.g. "ac-123" with the prefix "ac" (same rule as the server).
export function campaignIdFromCode(code, prefix) {
    if (!code || !prefix) {
        return null;
    }
    const escaped = prefix.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const match = new RegExp(`^${escaped}[-_]?(\\d+)(?:\\D.*)?$`, 'i').exec(String(code).trim());

    return match ? match[1] : null;
}

// Daily attributed revenue as a chart series (missing days are filled by sw-chart).
export function revenueSeries(days) {
    return (Array.isArray(days) ? days : []).map((day) => ({ x: Date.parse(`${day.date}T00:00:00Z`), y: day.revenue }));
}
