import { computed, ref } from 'vue';
import type { ComputedRef } from 'vue';

/** What a sortable header reads and does (SortTh.vue). */
export interface SortControl {
    /** The column's direction, when the rows are sorted by it. */
    sorted: (key: string) => 'asc' | 'desc' | null;
    /** A first click sorts the column high to low, a second low to high, a third puts the rows back as they came. */
    flip: (key: string) => void;
}

export interface TableSort<Row> extends SortControl {
    rows: ComputedRef<Row[]>;
}

/**
 * A plain record table sorted from its figure headers (prototype v1.1 `tablefilter.js` `sortable`, T12): only the
 * figure columns sort, by their numbers, the largest first; a row without a figure stays at the end either way. The
 * table is shown whole, so the rows are sorted here; a table paged on the server sorts there instead.
 */
export function useTableSort<Row>(rows: () => Row[], figures: Record<string, (row: Row) => number | null>): TableSort<Row> {
    const by = ref<{ key: string; descending: boolean } | null>(null);

    const sortedRows = computed(() => {
        const list = rows();
        const sort = by.value;
        const figure = sort ? figures[sort.key] : undefined;

        if (!sort || !figure) {
            return list;
        }

        return [...list].sort((a, b) => {
            const x = figure(a);
            const y = figure(b);

            if (x === null || y === null) {
                return x === y ? 0 : x === null ? 1 : -1;
            }

            return sort.descending ? y - x : x - y;
        });
    });

    function sorted(key: string): 'asc' | 'desc' | null {
        return by.value?.key === key ? (by.value.descending ? 'desc' : 'asc') : null;
    }

    function flip(key: string): void {
        const now = sorted(key);

        by.value = now === null ? { key, descending: true } : now === 'desc' ? { key, descending: false } : null;
    }

    return { rows: sortedRows, sorted, flip };
}
