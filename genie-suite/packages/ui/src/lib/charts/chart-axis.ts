/**
 * Nice-number Y-axis ticks for currency charts.
 * Returns ticks from top → 0 so they render top-to-bottom in a flex column.
 */
export function buildAxisTicks(maxValue: number, divisions = 3): number[] {
    const safeMax = Math.max(maxValue, 0);
    const raw = safeMax / divisions;
    const mag = 10 ** Math.floor(Math.log10(Math.max(raw, 1)));
    const n = raw / mag;
    const step = (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * mag;
    const top = Math.ceil(safeMax / step) * step;
    const ticks: number[] = [];

    for (let v = top; v >= 0; v -= step) {
        ticks.push(v);
    }

    return ticks;
}

function niceStep(span: number, divisions: number): number {
    const raw = span / divisions;
    const mag = 10 ** Math.floor(Math.log10(Math.max(raw, 1e-9)));
    const n = raw / mag;

    return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * mag;
}

/**
 * Nice-number Y-axis ticks for a zoomed (non-zero-based) domain.
 * Returns ticks from top → bottom covering [min, max].
 */
export function buildRangeAxisTicks(
    minValue: number,
    maxValue: number,
    divisions = 3,
): number[] {
    if (!Number.isFinite(minValue) || !Number.isFinite(maxValue)) {
        return [0];
    }

    if (maxValue <= minValue) {
        return [minValue];
    }

    const step = niceStep(maxValue - minValue, divisions);
    const bottom = Math.floor(minValue / step) * step;
    const top = Math.ceil(maxValue / step) * step;
    const steps = Math.round((top - bottom) / step);
    const ticks: number[] = [];

    for (let i = steps; i >= 0; i--) {
        ticks.push(Number((bottom + i * step).toPrecision(12)));
    }

    return ticks;
}

/**
 * Map a 0–100% rate onto the left bar Y domain so an overlay line shares the
 * plot height without a second Unovis axis.
 */
export function scaleRateToBarDomain(ratePct: number, yMax: number): number {
    if (!Number.isFinite(ratePct) || !Number.isFinite(yMax) || yMax <= 0) {
        return 0;
    }

    const clamped = Math.min(100, Math.max(0, ratePct));

    return (clamped / 100) * yMax;
}

/** Compact count axis / tooltip labels (120k, 1.5M). */
export function formatCompactCount(value: number): string {
    if (value >= 1e6) {
        const millions = value / 1e6;

        return `${millions % 1 === 0 ? millions.toFixed(0) : millions.toFixed(1)}M`;
    }

    if (value >= 1e3) {
        return `${Math.round(value / 1000)}k`;
    }

    return Math.round(value).toLocaleString('en-MY');
}

/** Compact RM axis / tooltip labels (RM120k, RM1.5M, RM0). */
export function formatAxisCurrency(value: number): string {
    if (value >= 1e6) {
        const m = value / 1e6;

        return `RM${m % 1 === 0 ? m.toFixed(0) : m.toFixed(1)}M`;
    }

    if (value >= 1e3) {
        return `RM${Math.round(value / 1e3)}k`;
    }

    return value === 0 ? 'RM0' : `RM${Math.round(value)}`;
}
