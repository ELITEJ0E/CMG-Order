import type { Ref } from 'vue';
import type { CompareAlign, CompareMode, DateRange, PeriodPresetId, StepUnit } from '../../lib/period';
import type { CalendarText } from '../calendar/types';

/** The Period and Compare filters' words, each already translated by the app. */
export interface PeriodFilterText {
    /** The Period pill's popover name: "Period". */
    period: string;
    /** The Period pill's x, for a screen reader: "Clear the Period filter". */
    clearPeriod: string;
    /** The presets' names (D1): "Today", "Last 28 Days", "Year to Date". */
    presets: Readonly<Record<PeriodPresetId, string>>;
    /** "Custom Range", the presets' last choice and Compare's. */
    customRange: string;
    /** ‹ › for a screen reader: "Back one day", "Forward one month". */
    steps: Readonly<Record<StepUnit, { back: string; forward: string }>>;
    /** The Compare pill's popover name: "Compare". */
    compare: string;
    /** The Compare pill's x, for a screen reader: "Clear the Compare filter". */
    clearCompare: string;
    /** Compare's menu: "Previous Period", "Previous Year"; its "custom" is Custom Range. */
    modes: Readonly<Record<Exclude<CompareMode, 'custom'>, string>>;
    /** Match By's heading and name: "Match By". */
    matchBy: string;
    /** From and To, the date fields' labels. */
    from: string;
    to: string;
    /** The calendar's foot, the last day with data: "Today". */
    today: string;
    /** "Cancel" and "Apply", the draft's buttons. */
    cancel: string;
    apply: string;
    calendar: CalendarText;
}

/**
 * What the Period and Compare pills read and change: the app's period, its comparison, and the days they may
 * cover. The app provides it (`providePeriodScope`) over its own filters; every range is a local midnight to the
 * end of a day, and `today` is the business date the app's server sends, never the browser's clock.
 */
export interface PeriodScope {
    /** The last day with figures, which every preset ends by. */
    today: Readonly<Ref<Date>>;
    /** The first day a period may start on. */
    earliest: Readonly<Ref<Date>>;
    /** The time Today's figures reach ("11:42am"), for Today's hover; else null. */
    todayTime: Readonly<Ref<string | null>>;
    /** Against Today, the time its comparison runs to ("12:00pm"); else null. */
    compareTime: Readonly<Ref<string | null>>;
    /** The line under the period's dates, translated: "Data available: 1 Jan 2025 – 6 Nov 2026"; else null. */
    availableText: Readonly<Ref<string | null>>;
    /** The period and the dates it is compared with; null until the app has them. */
    period: Readonly<Ref<DateRange | null>>;
    compare: Readonly<Ref<DateRange | null>>;
    mode: Readonly<Ref<CompareMode>>;
    align: Readonly<Ref<CompareAlign>>;
    /**
     * Whether the period is the last N days rolling with today, as the app's URL holds it (the CDP's `period=91`):
     * its comparison is then never to date or a year (`previousDays`). Left out, every period is dates picked.
     */
    rolling?: Readonly<Ref<boolean>>;
    /** The period the x returns to. */
    defaultPeriod: Readonly<Ref<DateRange | null>>;
    /**
     * Show `range`, comparing it as now, matched as the new period opens. `preset` is the preset chosen for it, if
     * any (not dates picked, even the same ones), so an app can keep a preset rolling.
     */
    applyPeriod(range: DateRange, preset?: PeriodPresetId): void;
    /** Compare in `mode` (a custom range takes `custom`), matched by `align` (else as now). */
    applyCompare(mode: CompareMode, custom?: DateRange, align?: CompareAlign): void;
    /** The words, in the reader's language; a ref, so a locale switch reaches an open page. */
    text: Readonly<Ref<PeriodFilterText>>;
}
