<script setup lang="ts">
import { computed } from 'vue';
import type { SortControl } from './tableSort';

/**
 * A figure column's header in a plain record table (prototype v1.1 T12), sorting the rows from its words as a list's
 * sort-only header does: ↕ at rest, ↓ high to low, ↑ low to high (`useTableSort`). The arrow takes no width of its own,
 * so a table is no wider for sorting.
 */
const props = defineProps<{
    sort: SortControl;
    /** The figure it sorts by, a key of `useTableSort`'s figures. */
    column: string;
}>();

const direction = computed(() => props.sort.sorted(props.column));
</script>

<template>
    <th scope="col" :aria-sort="direction === null ? undefined : direction === 'asc' ? 'ascending' : 'descending'">
        <button type="button" class="data-tbl-sort data-tbl-sort--overlay" :class="{ 'is-sorted': direction !== null }" :data-test="`sort-${column}`" @click="sort.flip(column)">
            <slot />
            <span class="data-tbl-arrow" aria-hidden="true">{{ direction === null ? '↕' : direction === 'asc' ? '↑' : '↓' }}</span>
        </button>
    </th>
</template>
