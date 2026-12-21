/**
 * How a ranking table sorts (hi-fi v0.1 spec, Sorting): select a figure's
 * header to rank by it, select it again to reverse. The first selection
 * keeps the table's own direction for the column it is ranked by (lowest
 * first for a rate where lower is worse), otherwise highest first. Blanks
 * sort last either way.
 */
export type SortDirection = 'asc' | 'desc';

export interface TableSort {
    key: string;
    direction: SortDirection;
}

/** The sort after selecting `key`'s header. */
export function nextSort(
    current: TableSort | null,
    key: string,
    ranked: TableSort | null,
): TableSort {
    if (current?.key === key) {
        return {
            key,
            direction: current.direction === 'desc' ? 'asc' : 'desc',
        };
    }

    return {
        key,
        direction: ranked?.key === key ? ranked.direction : 'desc',
    };
}

/** A sortable value: a figure, or a name sorted A to Z (a region). */
export type SortValue = number | string | null;

function compare(a: number | string, b: number | string): number {
    return typeof a === 'string' || typeof b === 'string'
        ? String(a).localeCompare(String(b))
        : a - b;
}

/** The rows by `value`, blanks last; equal rows keep their order. */
export function sortRows<Row>(
    rows: readonly Row[],
    value: (row: Row) => SortValue,
    direction: SortDirection,
): Row[] {
    const sign = direction === 'asc' ? 1 : -1;

    return rows
        .map((row, index) => ({ row, index, value: value(row) }))
        .sort((a, b) => {
            if (a.value === null || b.value === null) {
                if (a.value === b.value) {
                    return a.index - b.index;
                }

                return a.value === null ? 1 : -1;
            }

            return compare(a.value, b.value) * sign || a.index - b.index;
        })
        .map(({ row }) => row);
}
