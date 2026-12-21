import type { FunctionalComponent, SVGAttributes } from 'vue';
import type { Sentiment } from '../../lib/charts/midfi-dataviz';

export type KpiSentiment = Sentiment;

/** A figure's change against its comparison, already worked out and formatted by the caller. */
export interface KpiDelta {
    direction: 'up' | 'down' | 'steady';
    /** The change, formatted (e.g. "12.5%"); empty when there is none. */
    percentage: string;
    /** Said instead of the comparison's value when there is none (e.g. "No sales last week"). */
    context?: string;
}

/** One KPI card: every string is the caller's, already translated and formatted. */
export interface KpiCardData {
    label: string;
    value: string;
    tooltip: string;
    trend: KpiDelta;
    /** The spark line along the card's foot; none draws no line. */
    sparkline?: number[] | Record<string, number>;
    /** When set (e.g. [1, daysInMonth]), a partial series fills only part of the width. */
    sparklineXDomain?: [number, number];
    /** The spark line's last point is today, still trading (endsToday). */
    sparklineEndsToday?: boolean;
    /** A line under the change, such as the outlet behind the figure. */
    subText?: string;
    /** The comparison's label (e.g. "Yesterday"). */
    previousLabel?: string;
    /** The comparison's value. */
    previousValue?: string;
    /** A qualifier next to the label, such as the period. */
    periodQualifier?: string;
    /** An icon in the card's top right corner. */
    icon?: FunctionalComponent<SVGAttributes>;
    /** Whether the change is good or bad: colours the change and the spark line. */
    sentiment?: KpiSentiment;
}
