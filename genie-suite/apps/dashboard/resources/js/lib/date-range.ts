import {
    addDays,
    isSameDay,
    isWholeMonth,
    normalizeRange,
    parseIsoDate,
    rangeDayCount,
    startOfDay,
    toIsoDate,
} from '@genie/ui/lib/period';
import type { DateRange } from '@genie/ui/lib/period';
import type { DashboardFilterState } from '@/types/dashboard';

/**
 * Days and ranges of days: the suite's (`@genie/ui/lib/period`), and how the
 * Dashboard's filters hold a period and its comparison.
 */

export {
    addDays,
    CALENDAR_MIN_YEAR,
    DAY_LABELS,
    endOfMonth,
    isAfterDay,
    isBeforeDay,
    isSameDay,
    isWholeMonth,
    MONTH_LABELS,
    normalizeRange,
    parseIsoDate,
    rangeDayCount,
    startOfDay,
    startOfMonth,
    toIsoDate,
} from '@genie/ui/lib/period';
export type { DateRange } from '@genie/ui/lib/period';

function isIsoWeek(range: DateRange): boolean {
    return (
        range.start.getDay() === 1 &&
        isSameDay(range.end, addDays(range.start, 6))
    );
}

/** The filters' period keys for a range: a day, an ISO week, a whole month, or custom. */
export function filtersFromRange(
    range: DateRange,
): Pick<DashboardFilterState, 'period' | 'startDate' | 'endDate'> {
    const normalized = normalizeRange(range.start, range.end);
    const dates = {
        startDate: toIsoDate(normalized.start),
        endDate: toIsoDate(normalized.end),
    };

    if (isSameDay(normalized.start, normalized.end)) {
        return { period: 'daily', ...dates };
    }

    if (isWholeMonth(normalized)) {
        return { period: 'monthly', ...dates };
    }

    return { period: isIsoWeek(normalized) ? 'weekly' : 'custom', ...dates };
}

/** The filters' period; the server always sends one, so the fallback (today) is never seen. */
export function rangeFromFilters(filters: DashboardFilterState): DateRange {
    const start = parseIsoDate(filters.startDate);
    const end = parseIsoDate(filters.endDate);
    const today = startOfDay(new Date());

    return normalizeRange(start ?? end ?? today, end ?? start ?? today);
}

export function filtersFromCompareRange(
    range: DateRange,
): Pick<DashboardFilterState, 'compareStartDate' | 'compareEndDate'> {
    const normalized = normalizeRange(range.start, range.end);

    return {
        compareStartDate: toIsoDate(normalized.start),
        compareEndDate: toIsoDate(normalized.end),
    };
}

/** The filters' compare dates; without them, as many days just before the period. */
export function compareRangeFromFilters(
    filters: DashboardFilterState,
): DateRange {
    const start = parseIsoDate(filters.compareStartDate);
    const end = parseIsoDate(filters.compareEndDate);

    if (start && end) {
        return normalizeRange(start, end);
    }

    const period = rangeFromFilters(filters);
    const days = rangeDayCount(period);

    return normalizeRange(
        addDays(period.start, -days),
        addDays(period.start, -1),
    );
}
