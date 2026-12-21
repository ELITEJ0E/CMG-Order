import { formatDurationMmSs } from '@/lib/format';

/**
 * Renders a KPI's previous-period value in the same display shape (prefix,
 * decimals, % suffix) as its already-formatted current value — e.g.
 * formattedValue "RM 182,475", previousValue 170,856.32 -> "RM 170,856".
 * The raw previous value comes straight from the trend's rawPreviousValue
 * (see dashboard.ts::resolveTrendDelta), not reconstructed from a formatted
 * percentage string.
 */
export function formatPreviousValue(
    formattedValue: string,
    previousValue: number | null | undefined,
): string | undefined {
    if (previousValue === null || previousValue === undefined) {
        return undefined;
    }

    if (/^\d+:\d{2}$/.test(formattedValue)) {
        return formatDurationMmSs(previousValue);
    }

    const prefix = formattedValue.match(/^(RM\s*)/i)?.[1] ?? '';
    const suffix = formattedValue.endsWith('%') ? '%' : '';
    const raw = formattedValue
        .replace(/^RM\s*/i, '')
        .replace(/%$/, '')
        .replace(/,/g, '');

    if (!Number.isFinite(Number.parseFloat(raw))) {
        return undefined;
    }

    const decimals = raw.includes('.') ? (raw.split('.')[1]?.length ?? 0) : 0;
    const rounded = decimals === 0 ? Math.round(previousValue) : previousValue;
    const formatted = rounded.toLocaleString('en-MY', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    });

    return `${prefix}${formatted}${suffix}`;
}
