/** Shared Midfi chart-tooltip HTML (`.midfi-nc-tip`). */

export type MidfiNcTipRow = {
    key: string;
    value: string;
    /** When true, `value` is trusted HTML (e.g. a delta chip). */
    html?: boolean;
};

export function escapeHtml(value: string): string {
    return value
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;');
}

export function midfiDeltaChip(current: number, previous: number): string {
    const pct = ((current - previous) / previous) * 100;
    const cls = pct > 0 ? 'up' : pct < 0 ? 'dn' : '';
    const arrow = pct > 0 ? '▲ ' : pct < 0 ? '▼ ' : '→ ';

    return `<span class="${cls}">${arrow}${Math.abs(pct).toFixed(1)}%</span>`;
}

export function midfiNcTipHtml(head: string, rows: MidfiNcTipRow[]): string {
    const rowHtml = rows
        .map((row) => {
            const value = row.html ? row.value : escapeHtml(row.value);

            return `<div class="midfi-nc-tip-row"><span class="k">${escapeHtml(row.key)}</span><span class="v">${value}</span></div>`;
        })
        .join('');

    return `<div class="midfi-nc-tip"><div class="midfi-nc-tip-head">${escapeHtml(head)}</div>${rowHtml}</div>`;
}
