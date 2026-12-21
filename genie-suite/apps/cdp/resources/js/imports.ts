import { __ } from '@/i18n';
import type { ImportKind, ImportStatus } from '@/types/cdp';

// Labels for Import Members' codes (HITL 60). Call these during render, like __().

export function importKindLabel(kind: ImportKind): string {
    return {
        profiles: __('Customer profiles + consent'),
        balances: __('Opening points balances'),
    }[kind];
}

export function importKindLine(kind: ImportKind): string {
    return {
        profiles: __('Mobile, name, birthday, email and marketing consent for each channel'),
        balances: __("Each member's points balance and expiry from the old system"),
    }[kind];
}

export function importStatusLabel(status: ImportStatus): string {
    return {
        queued: __('Queued'),
        checking: __('Checking'),
        importing: __('Importing'),
        done: __('Done'),
        refused: __('Refused'),
        failed: __('Failed'),
    }[status];
}

/** The status chip's tone: running in Beely blue, done good, refused or failed bad. */
export function importStatusTone(status: ImportStatus): string {
    return {
        queued: 'status-chip--brand',
        checking: 'status-chip--brand',
        importing: 'status-chip--brand',
        done: 'status-chip--good',
        refused: 'status-chip--bad',
        failed: 'status-chip--bad',
    }[status];
}

export function importIsRunning(status: ImportStatus): boolean {
    return status === 'queued' || status === 'checking' || status === 'importing';
}

/** Other headers that name a field: the prototype's sample file calls where a Member joined `outlet_code` (HITL 60). */
const HEADER_ALIASES: Record<string, string> = { outlet_code: 'join_outlet' };

/**
 * The Beely field a file's column header names, if any: the header as the template has it, whatever its case, spaces
 * or dashes ("Points Balance", "points-balance"), or one of its other names.
 */
export function fieldForHeader(header: string, fields: string[]): string | null {
    const key = header.trim().toLowerCase().replace(/[\s-]+/g, '_');
    const field = HEADER_ALIASES[key] ?? key;

    return fields.includes(field) ? field : null;
}
