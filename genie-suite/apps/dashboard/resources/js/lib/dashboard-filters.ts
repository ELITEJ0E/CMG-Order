import { formatPeriodToken } from '@genie/ui/lib/period';
import { defaultAlign } from '@/lib/compare-filter';
import { parseIsoDate, rangeFromFilters } from '@/lib/date-range';
import type { DashboardFilterState } from '@/types/dashboard';

/**
 * Filters in the URL, written in the short form the server reads
 * (`DashboardFilters::fromRequest`): `period=2026-07&compare=year&outlets=1,2`.
 * Each key is written only when it differs from the default, so the default
 * view is a bare path. The server is the only reader: every page gets its
 * filters as a prop.
 */

const ALL: Record<'outlets' | 'channels' | 'orderTypes', string> = {
    outlets: 'all-outlets',
    channels: 'all-channels',
    orderTypes: 'all-order-types',
};

/** Keys the filters own, written now or read from older links. */
const FILTER_KEYS = new Set([
    'period',
    'compare',
    'align',
    'outlets',
    'channels',
    'orderTypes',
    'startDate',
    'endDate',
    'compareStartDate',
    'compareEndDate',
]);

function arraysEqual(a: string[], b: string[]): boolean {
    if (a.length !== b.length) {
        return false;
    }

    return a.every((value, index) => value === b[index]);
}

export function filtersEqual(
    a: DashboardFilterState,
    b: DashboardFilterState,
): boolean {
    return (
        arraysEqual(a.outlets, b.outlets) &&
        arraysEqual(a.channels, b.channels) &&
        arraysEqual(a.orderTypes, b.orderTypes) &&
        a.period === b.period &&
        a.startDate === b.startDate &&
        a.endDate === b.endDate &&
        a.compareStartDate === b.compareStartDate &&
        a.compareEndDate === b.compareEndDate &&
        a.compare === b.compare &&
        a.align === b.align
    );
}

/** True for a query key the filters own, such as `outlets` or `outlets[]`. */
export function isFilterKey(key: string): boolean {
    return FILTER_KEYS.has(key.replace(/\[\d*\]$/, ''));
}

/** `compare`: none for the previous period (the default), `year`, or the custom range. */
function compareToken(filters: DashboardFilterState): string | null {
    switch (filters.compare) {
        case 'year':
            return filters.compare;
        case 'custom':
            return filters.compareStartDate && filters.compareEndDate
                ? formatPeriodToken(
                      filters.compareStartDate,
                      filters.compareEndDate,
                  )
                : null;
        default:
            return null;
    }
}

/**
 * The filters as `key=value` pairs, already encoded: only what differs from
 * `defaults`, with list items comma separated and the commas left readable.
 */
export function filtersToQuery(
    filters: DashboardFilterState,
    defaults?: DashboardFilterState | null,
): string[] {
    const pairs: string[] = [];

    if (
        filters.startDate &&
        filters.endDate &&
        (filters.startDate !== defaults?.startDate ||
            filters.endDate !== defaults?.endDate)
    ) {
        pairs.push(
            `period=${formatPeriodToken(filters.startDate, filters.endDate)}`,
        );
    }

    const compare = compareToken(filters);

    if (compare) {
        pairs.push(`compare=${compare}`);
    }

    // Match By only where it isn't the period's own (the default period
    // ends on the business date, which tells This Month from a range).
    const today = parseIsoDate(defaults?.endDate);

    if (
        filters.align &&
        (!today ||
            filters.align !== defaultAlign(rangeFromFilters(filters), today))
    ) {
        pairs.push(`align=${filters.align}`);
    }

    for (const key of ['outlets', 'channels', 'orderTypes'] as const) {
        const ids = filters[key].filter((id) => id && id !== ALL[key]);

        if (ids.length > 0) {
            pairs.push(`${key}=${ids.map(encodeURIComponent).join(',')}`);
        }
    }

    return pairs;
}

/**
 * `target` with these filters: its own query is kept, except any filter keys
 * in it, which these filters replace. So `/outlet?id=12&preview=…` keeps `id`
 * and `preview`, and an older link's `startDate` makes way for `period`.
 */
export function filtersHref(
    target: string,
    filters?: DashboardFilterState | null,
    defaults?: DashboardFilterState | null,
): string {
    if (!target.startsWith('/')) {
        return target;
    }

    const [path = '/', query = ''] = target.split('?');
    const kept = [...new URLSearchParams(query)]
        .filter(([key]) => !isFilterKey(key))
        .map(
            ([key, value]) =>
                `${encodeURIComponent(key)}=${encodeURIComponent(value)}`,
        );
    const pairs = [
        ...kept,
        ...(filters ? filtersToQuery(filters, defaults) : []),
    ];

    return pairs.length > 0 ? `${path}?${pairs.join('&')}` : path;
}
