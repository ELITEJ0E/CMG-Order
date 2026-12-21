import { parseIsoDate } from '@/lib/date-range';
import { dateText } from '@/lib/date-text';

const EM_DASH = '—';

function withThousands(fixed: string): string {
    const negative = fixed.startsWith('-');
    const [integerPart, decimalPart] = (
        negative ? fixed.slice(1) : fixed
    ).split('.');
    const grouped = integerPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',');

    return (
        (negative ? '-' : '') +
        grouped +
        (decimalPart !== undefined ? `.${decimalPart}` : '')
    );
}

export function formatNumber(
    value: number | null | undefined,
    decimals = 0,
): string {
    if (value === null || value === undefined) {
        return EM_DASH;
    }

    return withThousands(value.toFixed(decimals));
}

export function formatCurrency(
    value: number | null | undefined,
    decimals = 2,
): string {
    if (value === null || value === undefined) {
        return EM_DASH;
    }

    return `RM ${formatNumber(value, decimals)}`;
}

/** Midfi `fmtRMfull`: two decimals under RM1,000 when not whole, otherwise rounded ringgit. */
export function formatRinggit(value: number | null | undefined): string {
    if (value === null || value === undefined) {
        return EM_DASH;
    }

    if (Math.abs(value) < 1000 && Math.round(value) !== value) {
        return `RM ${formatNumber(value, 2)}`;
    }

    return `RM ${formatNumber(Math.round(value), 0)}`;
}

export function formatCompactCurrency(
    value: number | null | undefined,
    decimals = 0,
): string {
    if (value === null || value === undefined) {
        return EM_DASH;
    }

    if (Math.abs(value) >= 1000) {
        return `RM ${formatNumber(value / 1000, decimals)}k`;
    }

    return `RM ${formatNumber(value, 0)}`;
}

/** A count in thousands or millions, one decimal: "84.2M", "25.3k", "940". */
export function formatCompactNumber(value: number | null | undefined): string {
    if (value === null || value === undefined) {
        return EM_DASH;
    }

    if (Math.abs(value) >= 1_000_000) {
        return `${formatNumber(value / 1_000_000, 1)}M`;
    }

    if (Math.abs(value) >= 1000) {
        return `${formatNumber(value / 1000, 1)}k`;
    }

    return formatNumber(value, 0);
}

export function formatSignedNumber(
    value: number | null | undefined,
    decimals = 0,
): string {
    if (value === null || value === undefined) {
        return EM_DASH;
    }

    const sign = value >= 0 ? '+' : '';

    return `${sign}${formatNumber(value, decimals)}`;
}

export function formatSignedCompactCurrency(
    value: number | null | undefined,
): string {
    if (value === null || value === undefined) {
        return EM_DASH;
    }

    const sign = value >= 0 ? '+' : '-';
    const absolute = Math.abs(value);

    if (absolute >= 1000) {
        return `${sign}RM ${formatNumber(Math.round(absolute / 1000), 0)}k`;
    }

    return `${sign}RM ${formatNumber(absolute, 0)}`;
}

export function formatPercent(
    value: number | null | undefined,
    decimals = 1,
): string {
    if (value === null || value === undefined) {
        return EM_DASH;
    }

    return `${formatNumber(value, decimals)}%`;
}

export function formatSignedPercent(
    value: number | null | undefined,
    decimals = 1,
): string {
    if (value === null || value === undefined) {
        return EM_DASH;
    }

    const sign = value >= 0 ? '+' : '';

    return `${sign}${formatNumber(value, decimals)}%`;
}

/** Duration as unbounded minutes + zero-padded seconds (e.g. 12:00, 1:05, 90:00). */
export function formatDurationMmSs(seconds: number | null | undefined): string {
    if (seconds === null || seconds === undefined) {
        return EM_DASH;
    }

    const total = Math.round(Math.abs(seconds));
    const mins = Math.floor(total / 60);
    const secs = total % 60;

    return `${mins}:${secs.toString().padStart(2, '0')}`;
}

/** Same as formatDurationMmSs but input is decimal minutes (e.g. 12.5 → 12:30). */
export function formatDurationMmSsFromMinutes(
    minutes: number | null | undefined,
): string {
    if (minutes === null || minutes === undefined) {
        return EM_DASH;
    }

    return formatDurationMmSs(minutes * 60);
}

/** Signed duration delta in mm:ss (e.g. +0:12, -1:05). */
export function formatSignedDurationMmSs(
    deltaSeconds: number | null | undefined,
): string {
    if (deltaSeconds === null || deltaSeconds === undefined) {
        return EM_DASH;
    }

    const sign = deltaSeconds >= 0 ? '+' : '-';
    const total = Math.round(Math.abs(deltaSeconds));
    const mins = Math.floor(total / 60);
    const secs = total % 60;

    return `${sign}${mins}:${secs.toString().padStart(2, '0')}`;
}

/** A calendar day's (YYYY-MM-DD) weekday as the reader's locale writes it, e.g. Friday. */
export function formatWeekday(day: string): string {
    return new Date(`${day}T00:00:00`).toLocaleDateString([], {
        weekday: 'long',
    });
}

/** A calendar day (YYYY-MM-DD) as the Guidelines write it: 12 Oct 2026. */
export function formatDay(day: string | null | undefined): string {
    const date = parseIsoDate(day);

    return date ? dateText(date) : EM_DASH;
}
