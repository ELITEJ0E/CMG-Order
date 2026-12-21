import type { PeriodFilterText, PeriodScope } from '@genie/ui/components/period-filter';
import { rangeText, timeText } from '@genie/ui/lib/date-text';
import {
    addDays,
    compareLine,
    comparisonColumn,
    comparisonName,
    defaultAlign,
    formatPeriodToken,
    normalizeRange,
    parseIsoDate,
    periodKind,
    periodText,
    rangeDayCount,
    shownMode,
    toIsoDate,
} from '@genie/ui/lib/period';
import type { CompareAlign, CompareMode, Comparison, DateRange, PeriodPresetId } from '@genie/ui/lib/period';
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { __, formatDate } from '@/i18n';
import { readSession, writeSession } from '@/session';
import type { AnalyticsPeriod, SharedProps } from '@/types/cdp';

/**
 * A CDP page's period as the shared Period and Compare pills see it (`@genie/ui/components/period-filter`, the
 * Dashboard's since W16a), over the URL the server reads (`App\Analytics\Period`, W16b2): `period` the dates (a
 * PeriodToken) or the last N days (bare digits, rolling with the as-of date), `compare` Previous Year (`year`) or a
 * custom range (a token), `align` Match By. Each is left out where it is the default, as `Period::query()` writes
 * them, so a page's URL after a pick is the `period.query` its links carry.
 */

/** The period a page opens on: the last 28 days (`Period::DEFAULT_DAYS`). */
export const DEFAULT_DAYS = 28;

/** The presets that roll with the as-of date: written as their days, so a link opened tomorrow still says "Last N Days". */
const ROLLING_PRESETS: Partial<Record<PeriodPresetId, number>> = { 'last-7-days': 7, 'last-28-days': 28, 'last-91-days': 91 };

/** The URL params the period owns. */
const PERIOD_PARAMS = ['period', 'compare', 'align'] as const;

/**
 * Whether the URL holds the period as the last N days (no `period`, or bare digits, as `Period::from` reads it):
 * then its comparison is never to date or a year (`previousDays`). Dates picked are a token, even a preset's dates.
 */
export function isRolling(period: AnalyticsPeriod): boolean {
    const value = period.query.period;

    return value === undefined || /^\+?[1-9]\d*$/.test(value);
}

function day(value: string): Date {
    return parseIsoDate(value) ?? new Date(NaN);
}

/** The as-of date, which every preset ends by. */
export function periodToday(period: AnalyticsPeriod): Date {
    return day(period.today);
}

/**
 * The dates the period asked for: its days up to its end. A period the first order cuts still runs from before it
 * (`start` is cut), so a cut Last 28 Days still names itself and steps as one.
 */
export function periodRange(period: AnalyticsPeriod): DateRange {
    const end = day(period.end);

    return normalizeRange(addDays(end, 1 - period.days), end);
}

/** The dates the period is compared with, whether or not they have data. */
export function compareRange(period: AnalyticsPeriod): DateRange {
    return normalizeRange(day(period.compare.start), day(period.compare.end));
}

/** The period and its comparison, for the shared lib's captions, legends and names. */
export function comparisonOf(period: AnalyticsPeriod): Comparison {
    return {
        mode: period.compare.mode,
        align: period.compare.align,
        period: periodRange(period),
        compare: compareRange(period),
        today: periodToday(period),
        rolling: isRolling(period),
    };
}

/**
 * A figure's comparison caption (Period and Comparison Guidelines §7): "vs prev 28 days", "vs same 28 days last year",
 * "vs 1 – 14 Sep 2026". The phrase is the shared lib's English, translated whole. Call during render, like __().
 */
export function comparisonLine(period: AnalyticsPeriod): string {
    return __(compareLine(comparisonOf(period)));
}

/**
 * A trend's key for the dashed line (Guidelines §8.1): "Previous Period", "Previous Year", or a custom range's dates
 * ("8–18 Oct 2026"). Undefined without a period, so the card keeps its own. Call during render, like __().
 */
export function comparisonLegend(period: AnalyticsPeriod | null | undefined): string | undefined {
    return period ? __(comparisonName(comparisonOf(period))) : undefined;
}

/**
 * A breakdown table's column for the comparison (Guidelines §8.2): as the legend, but "Comparison" for a custom range.
 * Undefined without a period, so the card keeps its own. Call during render, like __().
 */
export function comparisonColumnName(period: AnalyticsPeriod | null | undefined): string | undefined {
    return period ? __(comparisonColumn(comparisonOf(period))) : undefined;
}

/** The comparison's name, as the pill gives it without Match By: Previous Period, Previous Year or Custom Range. */
export function compareName(period: AnalyticsPeriod): string {
    const shown = shownMode(period.compare.mode, periodRange(period), periodToday(period), isRolling(period));

    return { previous: __('Previous Period'), year: __('Previous Year'), custom: __('Custom Range') }[shown];
}

/** The period's name, as the pill gives it: a preset's ("Last 28 Days"), else its own ("Sep 2026", "Sat, 31 Oct 2026"). */
export function periodName(period: AnalyticsPeriod): string {
    const range = periodRange(period);
    const kind = periodKind(range, periodToday(period));

    return kind in presetNames() ? presetNames()[kind as PeriodPresetId] : periodText(range, kind);
}

/** A name and its days for the export's About sheet, in the pill's words ("Sep", not Intl's "Sept"); a name that is its days once. */
function named(name: string, days: DateRange): string {
    const text = rangeText(days);

    return name === text ? name : `${name} (${text})`;
}

/**
 * The export's Period line: the period's name and the days it reports on ("Last 28 Days (6 Oct – 2 Nov 2026)"), a
 * range named by its days once ("10–30 Nov 2026"). The days start no earlier than the first order. Call during render.
 */
export function periodExportText(period: AnalyticsPeriod): string {
    return named(periodName(period), normalizeRange(day(period.start), day(period.end)));
}

/** The export's Compared with line ("Previous Year (7 Oct – 3 Nov 2025)"), or null with nothing to compare with. */
export function compareExportText(period: AnalyticsPeriod): string | null {
    return period.previous === null ? null : named(compareName(period), normalizeRange(day(period.previous.start), day(period.previous.end)));
}

function presetNames(): Record<PeriodPresetId, string> {
    return {
        today: __('Today'),
        yesterday: __('Yesterday'),
        'last-7-days': __('Last 7 Days'),
        'last-28-days': __('Last 28 Days'),
        'last-91-days': __('Last 91 Days'),
        'this-month': __('This Month'),
        'last-month': __('Last Month'),
        'year-to-date': __('Year to Date'),
        'last-12-months': __('Last 12 Months'),
    };
}

/** What the period is and how it compares, for `periodQuery`. */
export type PeriodChoice = {
    range: DateRange;
    /** The last N days, rolling with the as-of date: written as digits. */
    rolling: boolean;
    mode: CompareMode;
    align: CompareAlign;
    /** A custom comparison's dates. */
    custom: DateRange;
};

/** The Match By a period opens on: Exact Date for This Month and Year to Date as dates, else Day of Week (HITL 39). */
export function openingAlign(range: DateRange, today: Date, rolling: boolean): CompareAlign {
    return defaultAlign(range, today, rolling);
}

/**
 * The URL's params for a period, the short form `Period::query()` writes: the last N days as digits (none for 28),
 * other dates as a token; `compare` only for Previous Year or a custom range; `align` only where it is not the
 * period's own (`openingAlign`).
 */
export function periodQuery(choice: PeriodChoice, today: Date): Record<string, string> {
    const query: Record<string, string> = {};
    const days = rangeDayCount(choice.range);

    if (!choice.rolling) {
        query.period = formatPeriodToken(toIsoDate(choice.range.start), toIsoDate(choice.range.end));
    } else if (days !== DEFAULT_DAYS) {
        query.period = String(days);
    }

    if (choice.mode === 'year') {
        query.compare = 'year';
    } else if (choice.mode === 'custom') {
        query.compare = formatPeriodToken(toIsoDate(choice.custom.start), toIsoDate(choice.custom.end));
    }

    if (choice.align !== openingAlign(choice.range, today, choice.rolling)) {
        query.align = choice.align;
    }

    return query;
}

/** Whether a `compare` value is the period's (`year` or a date token), not an older link's "Compare with" picks. */
export function isPeriodCompare(value: string): boolean {
    return value === 'year' || /^\d{4}-\d{2}(-\d{2})?(\.\.\d{4}-\d{2}(-\d{2})?)?$/.test(value);
}

/**
 * The page's own params with the period's replaced by `query`: the outlets, a tab, the "Compare with" picks stay. An
 * older link's picks in `compare` move to `with`, where they are now, so the period's `compare` can take its place.
 */
export function periodParams(search: string, query: Record<string, string>): Record<string, string> {
    const params = new URLSearchParams(search);
    const compare = params.get('compare');

    if (compare !== null && !isPeriodCompare(compare) && !params.has('with')) {
        params.set('with', compare);
    }

    PERIOD_PARAMS.forEach((name) => params.delete(name));

    return { ...Object.fromEntries(params), ...query };
}

/**
 * The period a page's URL names, for a page whose server reads none on this view (a Voucher's tabs but Performance):
 * its links still carry the dates the reader came with. An older link's picks in `compare` are not the period's.
 */
export function urlPeriodQuery(url: string): Record<string, string> {
    const params = new URL(url, 'http://cdp.invalid').searchParams;

    return Object.fromEntries(
        PERIOD_PARAMS.flatMap((name) => {
            const value = params.get(name);

            return value === null || (name === 'compare' && !isPeriodCompare(value)) ? [] : [[name, value]];
        }),
    );
}

/** "?period=91&outlets=3" for a link, or "" with nothing to say. */
export function periodSearch(query: Record<string, string>, extra: Record<string, string> = {}): string {
    const search = new URLSearchParams({ ...query, ...extra }).toString();

    return search === '' ? '' : `?${search}`;
}

/** The last period page's query in this browser tab: the side menu's links to period pages carry it (v1.1 `cdp.period.v2`). */
export const rememberedPeriod = ref<Record<string, string> | null>(readSession<Record<string, string>>('cdp.period'));

/**
 * Keep the period a page shows for the tab's next period page. The default is kept too: what the URL shows is what is
 * kept. A page in a frame (a record's slide-in, the export's Default View capture) shares the tab's session but shows a
 * period it was given, so only the tab's own page keeps one.
 */
export function rememberPeriod(query: Record<string, string>): void {
    if (window.parent !== window) {
        return;
    }

    rememberedPeriod.value = { ...query };
    writeSession('cdp.period', query);
}

/**
 * The pages with a period, each reading `period`, `compare` and `align`: the side menu's, the figure pages under them,
 * a tier's, and a Segment's and a Voucher's (Segment Trend, the Voucher's Performance tab).
 */
const PERIOD_PAGES = ['/', '/lifecycle', '/orders/contribution', '/orders/habits', '/transactions', '/campaigns/performance', '/vouchers/performance', '/vouchers', '/loyalty/analytics', '/rewards', '/referrals', '/referrals/all', '/members/reachable'];
const PERIOD_PAGE_PATHS = [
    /^\/lifecycle\/[a-z-]+$/,
    /^\/orders\/(contribution|habits)\/[a-z-]+$/,
    /^\/(loyalty|referrals|vouchers|campaigns)\/performance\/[a-z-]+$/,
    /^\/loyalty\/tiers\/[A-Z][A-Z0-9_]*$/,
    /^\/(segments|vouchers)\/\d+$/,
];

export function takesPeriod(path: string): boolean {
    return PERIOD_PAGES.includes(path) || PERIOD_PAGE_PATHS.some((pattern) => pattern.test(path));
}

/**
 * A link to a period page with a period: the side menu's with the remembered one (v1.1 keeps one period for the visit),
 * a page's own links with the one it shows. A link that names its own period keeps it, and the link's other params stay
 * (`/vouchers?view=acquisition`). Other links are left as they are.
 */
export function withPeriod(href: string, query: Record<string, string> | null): string {
    if (!query || Object.keys(query).length === 0) {
        return href;
    }

    const url = new URL(href, 'http://cdp.invalid');

    if (url.origin !== 'http://cdp.invalid' || !takesPeriod(url.pathname) || PERIOD_PARAMS.some((name) => url.searchParams.has(name))) {
        return href;
    }

    Object.entries(query).forEach(([name, value]) => url.searchParams.set(name, value));

    return `${url.pathname}${url.search}${url.hash}`;
}

/**
 * A link to a period page with the period the tab last showed (`rememberedPeriod`), as the side menu's: v1.1 keeps one
 * period for the visit, so a period page opens on it however it is reached. Over a link that names its own period, a
 * link to another page, or with none remembered (a new tab), the link is left as it is. Reactive: call it during
 * render or in a computed, so the link follows a new pick.
 */
export function rememberedLink(href: string): string {
    return withPeriod(href, rememberedPeriod.value);
}

/** The time a moment reads in the merchants' timezone, and its day. */
function businessMoment(at: string): { day: string; hour: number; minute: number } {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-GB', {
            timeZone: 'Asia/Kuala_Lumpur',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        })
            .formatToParts(new Date(at))
            .map((part) => [part.type, part.value]),
    );

    return { day: `${parts.year}-${parts.month}-${parts.day}`, hour: Number(parts.hour), minute: Number(parts.minute) };
}

/** The time the as-of day's figures reach ("11:42am"): the last build's, when it ran on that day; else null. */
export function todayTimeOf(refreshedAt: string | null | undefined, asOf: string): string | null {
    if (!refreshedAt) {
        return null;
    }

    const at = businessMoment(refreshedAt);

    return at.day === asOf ? timeText(at.hour, at.minute) : null;
}

/** The pills' words, read again when the locale changes. Call during render, like __(). */
export function periodFilterText(): PeriodFilterText {
    return {
        period: __('Period'),
        clearPeriod: __('Clear the :name filter', { name: __('Period') }),
        presets: presetNames(),
        customRange: __('Custom Range'),
        steps: {
            day: { back: __('Back one day'), forward: __('Forward one day') },
            month: { back: __('Back one month'), forward: __('Forward one month') },
            year: { back: __('Back one year'), forward: __('Forward one year') },
        },
        compare: __('Compare'),
        clearCompare: __('Clear the :name filter', { name: __('Compare') }),
        modes: { previous: __('Previous Period'), year: __('Previous Year') },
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
            days: [__('Su'), __('Mo'), __('Tu'), __('We'), __('Th'), __('Fr'), __('Sa')],
        },
    };
}

/** What a period page gives the pills: its period, the first order's day and the as-of date. */
export type PeriodSource = { period: AnalyticsPeriod; firstOrderOn: string; asOf: string };

/**
 * The period scope a page's PeriodPicker provides: the period and comparison its URL asks for, and a pick visits the
 * same page with the new ones, keeping its other params and its scroll. Call in setup.
 */
export function createPeriodScope(source: () => PeriodSource): PeriodScope {
    const page = usePage<SharedProps>();

    const today = computed(() => periodToday(source().period));
    const earliest = computed(() => parseIsoDate(source().firstOrderOn) ?? day(source().period.firstDay));
    const period = computed<DateRange | null>(() => periodRange(source().period));
    const compare = computed<DateRange | null>(() => compareRange(source().period));
    const mode = computed<CompareMode>(() => source().period.compare.mode);
    const align = computed<CompareAlign>(() => source().period.compare.align);
    const rolling = computed(() => isRolling(source().period));

    function visit(query: Record<string, string>): void {
        const url = new URL(page.url, 'http://cdp.invalid');

        router.get(url.pathname, periodParams(url.search, query), { preserveScroll: true, preserveState: true });
    }

    return {
        today,
        earliest,
        todayTime: computed(() => todayTimeOf(page.props.sync?.refreshedAt, source().asOf)),
        compareTime: computed(() => null),
        availableText: computed(() => __('Data available: :from – :to', { from: formatDate(source().firstOrderOn), to: formatDate(source().asOf) })),
        period,
        compare,
        mode,
        align,
        rolling,
        defaultPeriod: computed(() => normalizeRange(addDays(today.value, 1 - DEFAULT_DAYS), today.value)),
        // A preset that rolls stays the last N days; dates picked, a step or another preset are dates. The comparison
        // keeps its mode (a custom range its dates), matched as the new period opens.
        applyPeriod(range: DateRange, preset?: PeriodPresetId): void {
            const isRolling = preset !== undefined && ROLLING_PRESETS[preset] !== undefined;

            visit(
                periodQuery(
                    { range, rolling: isRolling, mode: mode.value, align: openingAlign(range, today.value, isRolling), custom: compare.value ?? range },
                    today.value,
                ),
            );
        },
        applyCompare(next: CompareMode, custom?: DateRange, nextAlign: CompareAlign = align.value): void {
            const range = period.value;

            if (!range) {
                return;
            }

            visit(periodQuery({ range, rolling: rolling.value, mode: next, align: nextAlign, custom: custom ?? compare.value ?? range }, today.value));
        },
        text: computed(periodFilterText),
    };
}
