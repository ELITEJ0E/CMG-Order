import type { Comparison } from '@genie/ui/lib/period';
import { compareRangeFromFilters, rangeFromFilters } from '@/lib/date-range';
import type { DashboardFilterState } from '@/types/dashboard';

/**
 * The Compare pill's model: the suite's (`@genie/ui/lib/period`), and the
 * comparison the Dashboard's filters hold.
 */

export {
    COMPARE_ALIGN_LABELS,
    COMPARE_MODE_LABELS,
    compareHover,
    compareLine,
    compareModes,
    comparePillText,
    compareRangeFor,
    comparedSentence,
    comparisonColumn,
    comparisonName,
    comparisonPhrase,
    defaultAlign,
    isToDate,
    matchMoves,
    matchText,
    noComparisonText,
    partialComparisonText,
    previousIsYear,
    previousPeriodRange,
    shownMode,
    yearBeforeRange,
} from '@genie/ui/lib/period';
export type {
    CompareAlign,
    CompareMode,
    Comparison,
} from '@genie/ui/lib/period';

/** The filters' comparison. */
export function comparisonOf(
    filters: DashboardFilterState,
    today: Date,
): Comparison {
    return {
        mode: filters.compare ?? 'previous',
        align: filters.align ?? 'weekday',
        period: rangeFromFilters(filters),
        compare: compareRangeFromFilters(filters),
        today,
    };
}
