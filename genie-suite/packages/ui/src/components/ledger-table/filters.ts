import type { LedgerColumn, LedgerFilterSpec, LedgerFilterValue, LedgerLabels } from './types';

/**
 * A filter as the user left it, or null when it filters nothing: blank text, no ends to a range, or every choice of a
 * tick-list ticked (which is the same as no filter).
 */
export function normaliseFilter(spec: LedgerFilterSpec, value: LedgerFilterValue): LedgerFilterValue | null {
    // A number input's v-model gives a number, so whatever came is read as text.
    const text = (input: unknown): string | undefined => {
        const value = input === undefined || input === null ? '' : String(input).trim();

        return value === '' ? undefined : value;
    };

    switch (spec.kind) {
        case 'contains': {
            const contains = text(value.contains);

            return contains ? { contains } : null;
        }

        case 'oneOf': {
            const contains = spec.contains ? text(value.contains) : undefined;
            const known = spec.options.map((option) => option.value);
            const oneOf = (value.oneOf ?? known).filter((picked) => known.includes(picked));
            const narrows = oneOf.length > 0 && oneOf.length < known.length;

            if (!narrows && !contains) {
                return null;
            }

            return { ...(narrows ? { oneOf } : {}), ...(contains ? { contains } : {}) };
        }

        case 'range':
        case 'dates': {
            const from = text(value.from);
            const to = text(value.to);

            return from || to ? { ...(from ? { from } : {}), ...(to ? { to } : {}) } : null;
        }
    }
}

/**
 * How a filter in force reads on its chip, after the column's name: the ticked choices, the text, or the range.
 */
export function describeFilter<Row>(column: LedgerColumn<Row>, value: LedgerFilterValue, labels: LedgerLabels): string {
    if (column.describe) {
        return column.describe(value);
    }

    const spec = column.filter;

    if (!spec) {
        return '';
    }

    switch (spec.kind) {
        case 'contains':
            return `“${value.contains ?? ''}”`;

        case 'oneOf': {
            const picked = (value.oneOf ?? []).map((one) => spec.options.find((option) => option.value === one)?.label ?? one);
            const parts = picked.length > 0 ? [picked.join(', ')] : [];

            return [...parts, ...(value.contains ? [`“${value.contains}”`] : [])].join(' · ');
        }

        case 'range':
        case 'dates': {
            const prefix = spec.kind === 'range' ? (spec.prefix ?? '') : '';
            const from = value.from ? `${prefix}${value.from}` : undefined;
            const to = value.to ? `${prefix}${value.to}` : undefined;

            if (from && to) {
                return labels.between(from, to);
            }

            return from ? labels.atLeast(from) : labels.atMost(to ?? '');
        }
    }
}

/**
 * The sort after a click on the column's header: the other way round when it is already sorted on, otherwise its
 * first direction.
 */
export function nextSort<Row>(column: LedgerColumn<Row>, current: { key: string; descending: boolean }): { key: string; descending: boolean } {
    if (current.key === column.key) {
        return { key: column.key, descending: !current.descending };
    }

    return { key: column.key, descending: (column.sortFirst ?? (column.align === 'end' ? 'desc' : 'asc')) === 'desc' };
}
