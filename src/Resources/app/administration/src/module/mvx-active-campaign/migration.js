// Helpers of the migration wizard (same rules as IntegrationMigration on the server).
export const MODES = ['adopt', 'parallel', 'contacts_only'];
export const OUTCOMES = ['matched', 'new', 'conflict', 'ac_only'];
export const KINDS = ['contact', 'ecom_customer', 'order', 'field'];
export const ITEM_OUTCOMES = ['matched', 'conflict', 'ac_only', 'unmapped'];

const RUNNING = ['dry_run', 'applying'];

export function isRunning(run) {
    return Boolean(run) && RUNNING.includes(run.status);
}

// Wizard step of the latest run: detect (none or failed), dryRun, review, applying, done
export function stepOf(run) {
    if (!run || run.status === 'failed') {
        return 'detect';
    }

    return {
        dry_run: 'dryRun',
        reviewed: 'review',
        applying: 'applying',
        done: 'done',
    }[run.status] || 'detect';
}

// Choices after a detection: the only candidate is preselected, without one only contacts can migrate
export function defaultSelection(detected) {
    const connections = detected?.connections || [];
    const fields = (detected?.fields || []).filter((field) => field.source).map((field) => field.id);

    return {
        mode: connections.length > 0 ? 'adopt' : 'contacts_only',
        legacyConnectionId: detected?.suggestedConnectionId ?? null,
        fields,
        startSync: true,
    };
}

export function needsLegacyConnection(mode) {
    return mode !== 'contacts_only';
}

export function canStartDryRun(selection) {
    return MODES.includes(selection.mode) && (!needsLegacyConnection(selection.mode) || Boolean(selection.legacyConnectionId));
}

// Request body of the dry run
export function dryRunBody(selection) {
    return {
        mode: selection.mode,
        legacyConnectionId: needsLegacyConnection(selection.mode) ? Number(selection.legacyConnectionId) : null,
        fields: [...selection.fields],
        startSync: selection.startSync !== false,
    };
}

// Count tiles of a reviewed run (contacts and orders together)
export function tiles(run) {
    const totals = run?.counts?.totals || {};

    return OUTCOMES.map((key) => ({ key, value: Number(totals[key] || 0) }));
}

// Lines per kind and outcome of the report, for the summary table
export function reportRows(report) {
    return KINDS.filter((kind) => report && report[kind]).map((kind) => ({
        kind,
        matched: report[kind].matched || 0,
        new: report[kind].new || 0,
        conflict: report[kind].conflict || 0,
        acOnly: report[kind].ac_only || 0,
        unmapped: report[kind].unmapped || 0,
    }));
}

// Warning snippet keys of a detection or a run
export function warnings(detected) {
    return (detected?.warnings || []).filter((code) => ['recent_writes', 'already_synced', 'no_candidate'].includes(code));
}

export function outcomeVariant(outcome) {
    return {
        matched: 'success',
        conflict: 'danger',
        ac_only: 'info',
        unmapped: 'neutral',
    }[outcome] || 'neutral';
}

export function exportName(run, format) {
    return `activecampaign-migration-${run.id}.${format}`;
}
