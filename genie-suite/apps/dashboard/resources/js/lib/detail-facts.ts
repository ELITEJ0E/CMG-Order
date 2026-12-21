import { __ } from '@/i18n';
import { parseIsoDate } from '@/lib/date-range';
import type { MixRowData } from '@/types/generated/Sales';

/**
 * A row of a detail's Profile (hi-fi v0.1 `.bz-facts`): a label, then a
 * value, a status pill or chips, and an optional line under it.
 */
export interface DetailFact {
    label: string;
    value?: string;
    /** A small line under the value, such as the outlet's age. */
    sub?: string;
    /** A tag list, such as the channels; `count` sits beside the label. */
    chips?: string[];
    count?: string;
}

/** Whole years and months from `from` to `to`, or null for no or a later date. */
export function tenure(
    from: string | null,
    to: Date,
): { years: number; months: number } | null {
    const start = parseIsoDate(from);

    if (!start || start > to) {
        return null;
    }

    let months =
        (to.getFullYear() - start.getFullYear()) * 12 +
        (to.getMonth() - start.getMonth());

    if (to.getDate() < start.getDate()) {
        months -= 1;
    }

    return { years: Math.floor(months / 12), months: months % 12 };
}

/** "6 yrs 7 mos", "7 mos", "1 yr", or "Under a month". */
export function tenureText(span: { years: number; months: number }): string {
    const parts = [
        span.years === 1
            ? __('1 yr')
            : span.years > 1
              ? __(':count yrs', { count: span.years })
              : null,
        span.months === 1
            ? __('1 mo')
            : span.months > 1
              ? __(':count mos', { count: span.months })
              : null,
    ].filter((part): part is string => part !== null);

    return parts.length > 0 ? parts.join(' ') : __('Under a month');
}

/** The channels a record sold through in the period, largest first. */
export function soldThrough(mix: MixRowData[] | undefined): string[] {
    return (mix ?? [])
        .filter((row) => row.netSales > 0)
        .map((row) => row.label);
}
