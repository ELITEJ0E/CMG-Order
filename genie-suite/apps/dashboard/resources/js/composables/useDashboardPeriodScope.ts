import type {
    PeriodFilterText,
    PeriodScope,
} from '@genie/ui/components/period-filter';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { useDataSync } from '@/composables/useDataSync';
import { __ } from '@/i18n';
import { compareRangeFor, defaultAlign } from '@/lib/compare-filter';
import type { CompareAlign, CompareMode } from '@/lib/compare-filter';
import {
    CALENDAR_MIN_YEAR,
    compareRangeFromFilters,
    filtersFromCompareRange,
    filtersFromRange,
    parseIsoDate,
    rangeFromFilters,
    toIsoDate,
} from '@/lib/date-range';
import type { DateRange } from '@/lib/date-range';
import { dateText, timeText } from '@/lib/date-text';

/**
 * The page's period and comparison, for the Period and Compare pills
 * (`@genie/ui/components/period-filter`), over the Dashboard's filters:
 * PageFilters provides it. Today is the business date (`useDashboardFilters`).
 */
export function useDashboardPeriodScope(): PeriodScope {
    const { filters, defaultFilters, today, apply } = useDashboardFilters();

    const page = usePage();

    /**
     * The first day a period may start on: the Tenant's first day with
     * figures (`dataFrom`), else the calendar's own first day.
     */
    const earliest = computed(
        () =>
            parseIsoDate(page.props.dataFrom) ??
            new Date(CALENDAR_MIN_YEAR, 0, 1),
    );

    /** "Data available: 1 Jan 2025 – 6 Nov 2026" (§5.1), or null without a first day. */
    const availableText = computed(() => {
        const first = parseIsoDate(page.props.dataFrom);

        return first
            ? __('Data available: :from – :to', {
                  from: dateText(first),
                  to: dateText(today.value),
              })
            : null;
    });

    const { refreshedAt } = useDataSync();

    /**
     * The time today's figures reach ("11:42am"): the last Sync's, in the
     * merchants' timezone, when it ran today; else null.
     */
    const todayTime = computed(() => {
        const at = refreshedAt.value;

        if (!at) {
            return null;
        }

        const parts = Object.fromEntries(
            new Intl.DateTimeFormat('en-GB', {
                timeZone: page.props.timezone,
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
                hour: '2-digit',
                minute: '2-digit',
                hourCycle: 'h23',
            })
                .formatToParts(at)
                .map((part) => [part.type, part.value]),
        );

        return `${parts.year}-${parts.month}-${parts.day}` ===
            toIsoDate(today.value)
            ? timeText(Number(parts.hour), Number(parts.minute))
            : null;
    });

    /**
     * Against Today, the time its comparison runs to ("12:00pm"): the end of
     * the last hour the server reads it through (HITL 39); else null.
     */
    const compareTime = computed(() => {
        const hour = page.props.comparedTo;

        return typeof hour === 'number' ? timeText(hour, 0) : null;
    });

    const period = computed<DateRange | null>(() =>
        filters.value ? rangeFromFilters(filters.value) : null,
    );
    const compare = computed<DateRange | null>(() =>
        filters.value ? compareRangeFromFilters(filters.value) : null,
    );
    const mode = computed<CompareMode>(
        () => filters.value?.compare ?? 'previous',
    );
    const align = computed<CompareAlign>(
        () => filters.value?.align ?? 'weekday',
    );

    const defaultPeriod = computed<DateRange | null>(() =>
        defaultFilters.value ? rangeFromFilters(defaultFilters.value) : null,
    );

    /**
     * Show `range`, comparing it as now: Previous Period, Previous Year, or
     * the same custom dates, matched as the new period opens (HITL 39).
     */
    function applyPeriod(range: DateRange) {
        if (!filters.value || !compare.value) {
            return;
        }

        const nextAlign = defaultAlign(range, today.value);

        apply({
            ...filters.value,
            ...filtersFromRange(range),
            align: nextAlign,
            ...filtersFromCompareRange(
                compareRangeFor(
                    mode.value,
                    range,
                    compare.value,
                    nextAlign,
                    today.value,
                ),
            ),
        });
    }

    /** Compare in `next` mode (a custom range takes `custom`), matched by `nextAlign`. */
    function applyCompare(
        next: CompareMode,
        custom?: DateRange,
        nextAlign: CompareAlign = align.value,
    ) {
        if (!filters.value || !period.value || !compare.value) {
            return;
        }

        apply({
            ...filters.value,
            compare: next,
            align: nextAlign,
            ...filtersFromCompareRange(
                compareRangeFor(
                    next,
                    period.value,
                    custom ?? compare.value,
                    nextAlign,
                    today.value,
                ),
            ),
        });
    }

    /** The pills' words, read again when the locale changes. */
    const text = computed<PeriodFilterText>(() => ({
        period: __('Period'),
        clearPeriod: __('Clear the :name filter', { name: __('Period') }),
        presets: {
            today: __('Today'),
            yesterday: __('Yesterday'),
            'last-7-days': __('Last 7 Days'),
            'last-28-days': __('Last 28 Days'),
            'last-91-days': __('Last 91 Days'),
            'this-month': __('This Month'),
            'last-month': __('Last Month'),
            'year-to-date': __('Year to Date'),
            'last-12-months': __('Last 12 Months'),
        },
        customRange: __('Custom Range'),
        steps: {
            day: { back: __('Back one day'), forward: __('Forward one day') },
            month: {
                back: __('Back one month'),
                forward: __('Forward one month'),
            },
            year: {
                back: __('Back one year'),
                forward: __('Forward one year'),
            },
        },
        compare: __('Compare'),
        clearCompare: __('Clear the :name filter', { name: __('Compare') }),
        modes: {
            previous: __('Previous Period'),
            year: __('Previous Year'),
        },
        matchBy: __('Match By'),
        from: __('From'),
        to: __('To'),
        today: __('Today'),
        cancel: __('Cancel'),
        apply: __('Apply'),
        calendar: {
            previousMonth: __('Previous month'),
            nextMonth: __('Next month'),
            month: __('Month'),
            year: __('Year'),
            months: [
                __('January'),
                __('February'),
                __('March'),
                __('April'),
                __('May'),
                __('June'),
                __('July'),
                __('August'),
                __('September'),
                __('October'),
                __('November'),
                __('December'),
            ],
            days: [
                __('Su'),
                __('Mo'),
                __('Tu'),
                __('We'),
                __('Th'),
                __('Fr'),
                __('Sa'),
            ],
        },
    }));

    return {
        today,
        earliest,
        availableText,
        todayTime,
        compareTime,
        period,
        compare,
        mode,
        align,
        defaultPeriod,
        applyPeriod,
        applyCompare,
        text,
    };
}
