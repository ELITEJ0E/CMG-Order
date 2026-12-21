import { createI18n } from '@genie/i18n';
import localeRows from '../../../lang/locales.json';
import ms from '../../../lang/ms.json';
import zhCN from '../../../lang/zh_CN.json';

const i18n = createI18n({ locales: localeRows, catalogs: { ms, zh_CN: zhCN } });

/** Resolve one English sentence for the active document. Call this during render. */
export const __ = i18n.__;

/** The locales the language switcher offers, from lang/locales.json. */
export const locales = i18n.locales;

/**
 * The active locale's language tag, which every formatter below writes in. English is `en-GB` (lang/locales.json), so
 * dates read day first ("2 Nov 2026", "14:05"), as the hi-fi prototype writes them; money reads RM, the symbol (HITL 13).
 */
function htmlLang(): string {
    return i18n.locales.find((row) => row.id === i18n.currentLocale())?.htmlLang ?? 'en';
}

/** A date formatter that writes the suite's month words: `format` one date, `formatRange` two as one span. */
export type DateFormat = { format: (date: Date) => string; formatRange: (start: Date, end: Date) => string };

/**
 * Intl in the active locale (or `locale`), with the suite's month words: Intl's English writes September short as
 * "Sept" (CLDR 38 on), where CDP prototype v1.1 and the Period and Comparison Guidelines §3 write "Sep", as the period
 * pill does (`@genie/ui/lib/date-text`). Other languages keep Intl's own. Every date below is written through it.
 */
export function dateFormat(options: Intl.DateTimeFormatOptions, locale: string = htmlLang()): DateFormat {
    const intl = new Intl.DateTimeFormat(locale, options);
    const words = (parts: { type: string; value: string }[]): string => parts.map((part) => (part.type === 'month' && part.value === 'Sept' ? 'Sep' : part.value)).join('');

    return { format: (date) => words(intl.formatToParts(date)), formatRange: (start, end) => words(intl.formatRangeToParts(start, end)) };
}

/** A date and time in the active locale, e.g. "21 Oct 2026, 14:05". Call this during render. */
export function formatDateTime(iso: string): string {
    return dateFormat({ dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
}

/**
 * When a person did something, by their own clock: "Today, 09:42", "Yesterday, 16:05", "16 Oct, 15:12", with the year
 * when it is not this year's. Call this during render.
 */
export function formatWhen(iso: string, now: Date = new Date()): string {
    const at = new Date(iso);
    const time = dateFormat({ timeStyle: 'short' }).format(at);
    const midnight = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const days = Math.round((midnight.getTime() - new Date(at.getFullYear(), at.getMonth(), at.getDate()).getTime()) / 86_400_000);

    if (days <= 0) {
        return __('Today, :time', { time });
    }

    if (days === 1) {
        return __('Yesterday, :time', { time });
    }

    const day = dateFormat({ day: 'numeric', month: 'short', year: at.getFullYear() === now.getFullYear() ? undefined : 'numeric' }).format(at);

    return __(':day, :time', { day, time });
}

/**
 * A date in the active locale, e.g. "21 Oct 2026". A calendar date (`2026-10-21`, such as a birthday) is shown as
 * that day wherever the browser is. Call this during render.
 */
export function formatDate(value: string): string {
    const calendarDate = /^\d{4}-\d{2}-\d{2}$/.test(value);

    return dateFormat({ dateStyle: 'medium', timeZone: calendarDate ? 'UTC' : undefined }).format(new Date(value));
}

/**
 * The CDP's short date (prototype v1.1 `dshort`): "20 Oct" in the year of `today`, "20 Oct 2025" in any other, as All
 * Orders writes a day. `today` is the data's own day (`Y-m-d`), the browser's when none is given. Call this during
 * render.
 */
export function formatShortDate(value: string, today?: string): string {
    const timeZone = /^\d{4}-\d{2}-\d{2}$/.test(value) ? 'UTC' : undefined;
    const at = new Date(value);
    const year = new Intl.DateTimeFormat('en', { year: 'numeric', timeZone }).format(at);
    const thisYear = today ? today.slice(0, 4) : String(new Date().getFullYear());

    return dateFormat({ day: 'numeric', month: 'short', year: year === thisYear ? undefined : 'numeric', timeZone }).format(at);
}

/** A moment as the short date writes its day, then its time: "20 Oct, 15:12", "20 Oct 2025, 15:12". Call this during render. */
export function formatShortDateTime(iso: string, today?: string): string {
    return `${formatShortDate(iso, today)}, ${dateFormat({ timeStyle: 'short' }).format(new Date(iso))}`;
}

/** A calendar date as a chart's axis writes it, e.g. "6 Oct". Call this during render. */
export function formatDayMonth(value: string): string {
    return dateFormat({ day: 'numeric', month: 'short', timeZone: 'UTC' }).format(new Date(value));
}

/** A calendar date in full, e.g. "Wednesday 25 November 2026" (Home's greeting). Call this during render. */
export function formatLongDate(value: string): string {
    return dateFormat({ dateStyle: 'full', timeZone: 'UTC' }).format(new Date(value));
}

/** A calendar date with its weekday, short, e.g. "Tue 3 Nov" (Coming Up, the Calendar). Call this during render. */
export function formatWeekdayDay(value: string): string {
    return dateFormat({ weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' }).format(new Date(value));
}

/** Two calendar dates as one span in the active locale, e.g. "27 Jul – 2 Aug 2026", "6–12 Oct 2026". Call this during render. */
export function formatDateSpan(start: string, end: string): string {
    return dateFormat({ dateStyle: 'medium', timeZone: 'UTC' }).formatRange(new Date(start), new Date(end));
}

/** A whole number in the active locale, e.g. "1,234". Call this during render. */
export function formatNumber(value: number): string {
    return new Intl.NumberFormat(htmlLang()).format(value);
}

/** A number to one decimal place at most (or `digits`) in the active locale, e.g. "1.4". Call this during render. */
export function formatDecimal(value: number, digits = 1): string {
    return new Intl.NumberFormat(htmlLang(), { maximumFractionDigits: digits }).format(value);
}

/** A number to exactly `digits` decimal places in the active locale, e.g. "3.70" (v1.1's `toFixed`). Call this during render. */
export function formatFixed(value: number, digits: number): string {
    return new Intl.NumberFormat(htmlLang(), { minimumFractionDigits: digits, maximumFractionDigits: digits }).format(value);
}

/** An amount in minor units (sen) as money in the active locale, by its symbol, e.g. "RM 29.48" (HITL 13). Call this during render. */
export function formatMoney(minor: number, currency: string): string {
    return new Intl.NumberFormat(htmlLang(), { style: 'currency', currency, currencyDisplay: 'narrowSymbol' }).format(minor / 100);
}

/** An amount in minor units (sen) as money to the whole unit, e.g. "RM 50,300". Call this during render. */
export function formatMoneyWhole(minor: number, currency: string): string {
    return new Intl.NumberFormat(htmlLang(), { style: 'currency', currency, currencyDisplay: 'narrowSymbol', maximumFractionDigits: 0 }).format(Math.round(minor / 100));
}

/** A number short, as a chart's axis writes it, e.g. "10K", "1.5". Call this during render. */
export function formatCompact(value: number): string {
    return new Intl.NumberFormat(htmlLang(), { notation: 'compact', maximumFractionDigits: 1 }).format(value);
}

/** An amount in minor units (sen) short, as a chart's axis writes it, e.g. "RM 1.2k". Call this during render. */
export function formatMoneyCompact(minor: number, currency: string): string {
    return new Intl.NumberFormat(htmlLang(), { style: 'currency', currency, currencyDisplay: 'narrowSymbol', notation: 'compact', maximumFractionDigits: 1 }).format(minor / 100);
}

/** A month of the year (1–12) by its short name in the active locale, e.g. "Oct". Call this during render. */
export function formatMonth(month: number): string {
    return dateFormat({ month: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2026, month - 1, 1)));
}

/** A day of the week (ISO, 1 for Monday) by its short name in the active locale, e.g. "Mon". Call this during render. */
export function formatWeekday(day: number): string {
    return dateFormat({ weekday: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2026, 0, 4 + day)));
}

/** A calendar month (`2026-10`) in the active locale, e.g. "Oct 2026". Call this during render. */
export function formatYearMonth(value: string): string {
    const [year, month] = value.split('-').map(Number);

    return dateFormat({ month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(year, month - 1, 1)));
}

/** A calendar month (`2026-10`) by its short name alone, e.g. "Oct". Call this during render. */
export function formatShortMonth(value: string): string {
    const [year, month] = value.split('-').map(Number);

    return dateFormat({ month: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(year, month - 1, 1)));
}

/** A calendar month (`2026-10`) as a chart's axis writes it, e.g. "Oct 26". Call this during render. */
export function formatAxisMonth(value: string): string {
    const [year, month] = value.split('-').map(Number);

    return dateFormat({ month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(year, month - 1, 1)));
}

/** A ratio as a percentage to one decimal place in the active locale, e.g. 0.789 as "78.9%". Call this during render. */
export function formatShare(ratio: number): string {
    return new Intl.NumberFormat(htmlLang(), { style: 'percent', minimumFractionDigits: 1, maximumFractionDigits: 1 }).format(ratio);
}

/** A ratio as a whole percentage in the active locale, e.g. 2.5 as "250%". Call this during render. */
export function formatPercent(ratio: number): string {
    return new Intl.NumberFormat(htmlLang(), { style: 'percent', maximumFractionDigits: 0 }).format(ratio);
}
