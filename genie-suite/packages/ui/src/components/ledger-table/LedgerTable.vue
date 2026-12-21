<script setup lang="ts" generic="Row">
import { IconChevronDown, IconChevronLeft, IconChevronRight, IconChevronUp, IconSelector, IconX } from '@tabler/icons-vue';
import { computed } from 'vue';
import { Button } from '../button';
import { describeFilter, nextSort } from './filters';
import LedgerFilterPopover from './LedgerFilterPopover.vue';
import type { LedgerColumn, LedgerFilters, LedgerFilterValue, LedgerLabels, LedgerPage, LedgerSort } from './types';

/**
 * A long list read a page at a time (slice 12d, D14): each column sorts and filters from its header, the filters in
 * force show as chips, and a pager sits below. One definition per column drives all of it. The table holds no data and
 * no state: it says what was asked for, and the page reads it.
 */
const props = defineProps<{
    /** Every column, in order; `visible` picks those shown. A hidden column's filter still shows as a chip. */
    columns: LedgerColumn<Row>[];
    visible: string[];
    rows: Row[];
    rowKey: (row: Row) => string | number;
    sort: LedgerSort;
    filters: LedgerFilters;
    page: LedgerPage;
    perPage: number;
    perPageOptions: number[];
    labels: LedgerLabels;
}>();

const emit = defineEmits<{
    sort: [sort: LedgerSort];
    filter: [key: string, value: LedgerFilterValue | null];
    clearFilters: [];
    page: [page: number];
    perPage: [perPage: number];
}>();

defineSlots<{
    /** What the filtered list holds, before its chips, e.g. "38,957 orders". */
    summary?: () => unknown;
    /** Shown in place of the rows when no row matches. */
    empty?: () => unknown;
    /** Said, with a way back, when every column is unticked. */
    noColumns?: () => unknown;
} & Record<`cell-${string}`, (scope: { row: Row; value: string }) => unknown>>();

const shown = computed(() => props.columns.filter((column) => props.visible.includes(column.key)));

const chips = computed(() => props.columns
    .filter((column) => props.filters[column.key] !== undefined)
    .map((column) => ({ key: column.key, text: `${column.label}: ${describeFilter(column, props.filters[column.key], props.labels)}` })));

function ariaSort(column: LedgerColumn<Row>): 'ascending' | 'descending' | undefined {
    if (props.sort.key !== column.key) {
        return undefined;
    }

    return props.sort.descending ? 'descending' : 'ascending';
}
</script>

<template>
    <div data-slot="ledger-table" class="overflow-hidden rounded-lg border">
        <div v-if="chips.length > 0" class="flex flex-wrap items-center gap-1.5 border-b px-4 py-2.5 text-sm" data-test="filter-chips">
            <slot name="summary" />
            <span v-if="$slots.summary" class="text-muted-foreground" aria-hidden="true">·</span>
            <button
                v-for="chip in chips"
                :key="chip.key"
                type="button"
                class="border-primary/30 bg-primary/10 text-primary hover:bg-primary/15 inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-medium"
                :aria-label="labels.removeFilter(chip.text)"
                :data-test="`chip-${chip.key}`"
                @click="emit('filter', chip.key, null)"
            >
                {{ chip.text }}<IconX class="size-3 opacity-80" aria-hidden="true" />
            </button>
            <button type="button" class="text-primary text-xs font-medium underline underline-offset-2" data-test="clear-filters" @click="emit('clearFilters')">
                {{ labels.clearAll }}
            </button>
        </div>

        <div v-if="shown.length === 0" class="flex flex-col items-center gap-2 px-4 py-12 text-center text-sm" data-test="no-columns">
            <p class="font-medium">{{ labels.noColumns }}</p>
            <slot name="noColumns" />
        </div>

        <template v-else>
            <div class="relative overflow-x-auto">
                <table class="min-w-full table-fixed text-sm">
                    <colgroup>
                        <col v-for="column in shown" :key="column.key" :style="column.width ? { width: `${column.width}px` } : undefined">
                    </colgroup>
                    <thead class="bg-muted text-muted-foreground text-left text-xs">
                        <tr>
                            <th
                                v-for="column in shown"
                                :key="column.key"
                                scope="col"
                                class="overflow-hidden px-3 py-1.5 font-medium whitespace-nowrap"
                                :class="filters[column.key] ? 'bg-primary/10 text-primary' : ''"
                                :aria-sort="ariaSort(column)"
                                :data-test="`th-${column.key}`"
                            >
                                <div class="flex items-center gap-0.5" :class="column.align === 'end' ? 'justify-end' : ''">
                                    <button
                                        v-if="column.sortable"
                                        type="button"
                                        class="hover:text-foreground inline-flex min-w-0 items-center gap-1"
                                        :class="sort.key === column.key ? 'text-foreground' : ''"
                                        :aria-label="labels.sortBy(column.label)"
                                        :data-test="`sort-${column.key}`"
                                        @click="emit('sort', nextSort(column, sort))"
                                    >
                                        <span class="truncate">{{ column.label }}</span>
                                        <IconChevronDown v-if="sort.key === column.key && sort.descending" class="size-3 shrink-0" aria-hidden="true" />
                                        <IconChevronUp v-else-if="sort.key === column.key" class="size-3 shrink-0" aria-hidden="true" />
                                        <IconSelector v-else class="size-3 shrink-0 opacity-40" aria-hidden="true" />
                                    </button>
                                    <span v-else class="truncate">{{ column.label }}</span>
                                    <LedgerFilterPopover
                                        v-if="column.filter"
                                        :column="column as LedgerColumn<never>"
                                        :value="filters[column.key]"
                                        :labels="labels"
                                        @apply="(value) => emit('filter', column.key, value)"
                                    />
                                </div>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="rowKey(row)" class="hover:bg-muted/50 border-t" :data-test="`row-${rowKey(row)}`">
                            <td
                                v-for="column in shown"
                                :key="column.key"
                                class="overflow-hidden px-3 py-2 text-ellipsis whitespace-nowrap"
                                :class="column.align === 'end' ? 'text-right tabular-nums' : ''"
                            >
                                <slot :name="`cell-${column.key}`" :row="row" :value="column.value(row)">{{ column.value(row) }}</slot>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="rows.length === 0" class="border-t px-4 py-10" data-test="no-rows">
                <slot name="empty" />
            </div>
        </template>

        <nav class="text-muted-foreground flex flex-wrap items-center gap-x-4 gap-y-2 border-t px-4 py-2.5 text-xs" :aria-label="labels.page(page.page, page.lastPage)">
            <label class="flex items-center gap-2">
                {{ labels.rowsPerPage }}
                <select
                    class="border-input bg-background text-foreground rounded border px-1 py-0.5"
                    :value="perPage"
                    data-test="per-page"
                    @change="emit('perPage', Number(($event.target as HTMLSelectElement).value))"
                >
                    <option v-for="option in perPageOptions" :key="option" :value="option">{{ option }}</option>
                </select>
            </label>
            <span data-test="page-range">{{ labels.range(page.from, page.to, page.total) }}</span>
            <span class="ml-auto flex items-center gap-2">
                {{ labels.page(page.page, page.lastPage) }}
                <Button variant="outline" size="icon-xs" :disabled="page.page <= 1" :aria-label="labels.previous" data-test="previous-page" @click="emit('page', page.page - 1)">
                    <IconChevronLeft />
                </Button>
                <Button variant="outline" size="icon-xs" :disabled="page.page >= page.lastPage" :aria-label="labels.next" data-test="next-page" @click="emit('page', page.page + 1)">
                    <IconChevronRight />
                </Button>
            </span>
        </nav>
    </div>
</template>
