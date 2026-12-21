import { formatNumber } from '@/lib/format';
import type { KpiSentiment, TrendDelta } from '@/types/dashboard';
import type { DeltaCellValue } from '@/types/dashboard-viz';

/**
 * The status rule (hi-fi v1.2, 51_status): every change, and every line or
 * mark that draws one, is good, bad or flat by one rule. A change is flat
 * within 1.0 of no change, in the unit it is printed in (1.0% for an amount,
 * 1.0pp for a rate), judged on the printed figure so the colour never
 * disagrees with the number beside it. Past that it is good when it moves
 * the way the measure is better, else bad. A measure that is better neither
 * way (Top 10 Items' Share) is always flat.
 *
 * Good draws in --st-up (green), bad in --st-down (red), flat in --st-flat
 * (grey), each with its -bg and -ink. A flat change shows no arrow.
 */
export type ChangeStatus = 'good' | 'bad' | 'flat';

/** Which way a measure is better: Net Sales higher, Prep Time lower, Top 10 Items' Share neither. */
export type Better = 'higher' | 'lower' | 'neither';

/** A change smaller than this, in its printed unit, is flat. */
export const CHANGE_THRESHOLD = 1;

/** The status of a change given as a signed number in its printed unit (+2.4 for +2.4% or +2.4pp). */
export function changeStatus(
    change: number | null | undefined,
    better: Better = 'higher',
): ChangeStatus {
    if (change == null || !Number.isFinite(change) || better === 'neither') {
        return 'flat';
    }

    // As printed, to one decimal: +0.96% shows as +1.0% and is past the threshold.
    const shown = Math.round(change * 10) / 10;

    if (Math.abs(shown) < CHANGE_THRESHOLD) {
        return 'flat';
    }

    return shown > 0 === (better === 'higher') ? 'good' : 'bad';
}

/**
 * A printed change as a signed number: "+2.5%" is 2.5, "−1,204.0%" is
 * -1204. The direction gives the sign when the text has none; null when
 * there is no figure.
 */
export function signedChange(
    text: string | undefined,
    direction: TrendDelta['direction'] = 'up',
): number | null {
    if (!text || text.trim() === '') {
        return null;
    }

    const magnitude = Number.parseFloat(
        text.replace(/[,\s]/g, '').replace(/^[^0-9.]*/, ''),
    );

    if (!Number.isFinite(magnitude)) {
        return null;
    }

    if (direction === 'steady') {
        return 0;
    }

    return direction === 'down' ? -Math.abs(magnitude) : Math.abs(magnitude);
}

/** The status of a trend's printed change. */
export function trendStatus(
    trend: TrendDelta | undefined,
    better: Better = 'higher',
): ChangeStatus {
    return changeStatus(
        trend ? signedChange(trend.percentage, trend.direction) : null,
        better,
    );
}

/** The status of a change cell (DeltaCell, a table's Change column). */
export function cellStatus(
    cell: Partial<Pick<DeltaCellValue, 'value' | 'direction' | 'better'>>,
): ChangeStatus {
    return changeStatus(
        signedChange(cell.value, cell.direction),
        cell.better ?? 'higher',
    );
}

/** The mark colour of a status, for lines, spark lines and bars. */
export function statusColor(status: ChangeStatus): string {
    return `var(--st-${STATUS_TOKEN[status]})`;
}

/** The status token's name: --st-up, --st-down, --st-flat (with -bg and -ink). */
export const STATUS_TOKEN: Record<ChangeStatus, 'up' | 'down' | 'flat'> = {
    good: 'up',
    bad: 'down',
    flat: 'flat',
};

/** The shared KPI card's word for a status. */
export function kpiSentiment(status: ChangeStatus): KpiSentiment {
    return status === 'good' ? 'good' : status === 'bad' ? 'warn' : 'neutral';
}

/**
 * A printed change without its sign: "+6.2%" reads "6.2%" (hi-fi v1.2's
 * “▲ 6.2%”). Where a change is drawn with its arrow, the arrow alone gives
 * the direction, and a flat change shows neither (“0.2%”).
 */
export function changeText(text: string): string {
    return text.replace(/^\s*[+\-−]\s*/, '');
}

/**
 * A change drawn with no pill, as text: “▲ 6.2%”, “▼ 3.1%”, or “0.2%” within
 * the threshold (the Live tiles, Same-Store Growth's tooltip). `change` is
 * in its printed unit.
 */
export function arrowedChange(change: number, unit = '%'): string {
    const rounded = Math.round(change * 10) / 10;
    const size = `${formatNumber(Math.abs(rounded), 1)}${unit}`;

    if (Math.abs(rounded) < CHANGE_THRESHOLD) {
        return size;
    }

    return `${rounded > 0 ? '▲' : '▼'} ${size}`;
}
