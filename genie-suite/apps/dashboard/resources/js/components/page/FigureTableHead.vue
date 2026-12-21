<script setup lang="ts">
import ColumnFilter from '@/components/page/ColumnFilter.vue';
import type { ColumnFilterSpec } from '@/components/page/ColumnFilter.vue';
import type { SortDirection } from '@/lib/table-sort';

export interface FigureHeadCell {
    key: string;
    label: string;
    class?: Record<string, boolean> | string;
    /** Sorts on a click; `arrow` and `ariaSort` say how it sorts now. */
    sortable: boolean;
    sorted: boolean;
    arrow: string;
    ariaSort?: 'none' | 'ascending' | 'descending';
    /** A text column's menu: sort by its names, filter by its values. */
    filter?: ColumnFilterSpec;
    /** How the column sorts the table now, if it does. */
    direction?: SortDirection | null;
}

/**
 * FigureTable's header row. The table draws it twice: once in the table,
 * for screen readers and the column widths, and once in the strip pinned
 * over it (`pinned`), whose cells take the table's measured `widths` and
 * whose buttons are left out of the tab order, the table's own taking the
 * keyboard.
 */
defineProps<{
    cells: FigureHeadCell[];
    pinned?: boolean;
    widths?: number[];
}>();

defineEmits<{
    select: [key: string];
    sort: [key: string, direction: SortDirection];
}>();

function width(widths: number[] | undefined, index: number) {
    const value = widths?.[index];

    return value === undefined
        ? undefined
        : {
              width: `${value}px`,
              minWidth: `${value}px`,
              maxWidth: `${value}px`,
          };
}
</script>

<template>
    <tr>
        <th
            v-for="(cell, index) in cells"
            :key="cell.key"
            :scope="pinned ? undefined : 'col'"
            :class="cell.class"
            :style="width(widths, index)"
            :aria-sort="pinned ? undefined : cell.ariaSort"
        >
            <ColumnFilter
                v-if="cell.filter"
                :label="cell.label"
                :filter="cell.filter"
                :sorted="cell.direction ?? null"
                :pinned="pinned"
                @sort="(direction) => $emit('sort', cell.key, direction)"
            />
            <button
                v-else-if="cell.sortable"
                type="button"
                class="data-tbl-sort"
                :class="{ 'is-sorted': cell.sorted }"
                :tabindex="pinned ? -1 : undefined"
                @click="$emit('select', cell.key)"
            >
                {{ cell.label }}
                <span class="data-tbl-arrow" aria-hidden="true">
                    {{ cell.arrow }}
                </span>
            </button>
            <template v-else>{{ cell.label }}</template>
        </th>
    </tr>
</template>
