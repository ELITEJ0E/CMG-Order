import { tradedSpan, trendPoints } from '@/lib/trend-chart';
import type { DashboardFilterState } from '@/types/dashboard';
import type { TrendInterval } from '@/types/generated/Shared';

export type Spark = {
    values: number[];
    /** The x axis' first and last point, when the line stops short of it. */
    xDomain?: [number, number];
};

/**
 * A KPI card's spark line from a measure's series, on the trend's points
 * (lib/trend-chart): by the hour, from the first to the last hour that
 * traded, filling the card; otherwise on every point of the period, so a
 * period still running (this month, the year to date) fills only the part
 * it has reached.
 */
export function sparkOf(
    series: readonly number[],
    interval: TrendInterval,
    filters: Pick<DashboardFilterState, 'startDate' | 'endDate'>,
): Spark {
    if (interval === 'hour') {
        const span = tradedSpan([series]);

        return {
            values: span ? series.slice(span[0], span[1] + 1) : [...series],
        };
    }

    const count = trendPoints(
        filters.startDate,
        filters.endDate,
        interval,
    ).length;

    return {
        values: [...series],
        xDomain:
            series.length > 0 && series.length < count
                ? [0, count - 1]
                : undefined,
    };
}
