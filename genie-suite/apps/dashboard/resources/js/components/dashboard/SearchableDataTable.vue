<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import DashboardDataTableShell from '@/components/dashboard/DashboardDataTableShell.vue';
import DeltaCell from '@/components/dashboard/DeltaCell.vue';
import StatusPill from '@/components/dashboard/StatusPill.vue';
import type { StatusPillTone } from '@/types/dashboard-viz';

export type SearchableColumn = {
    key: string;
    label: string;
    align?: 'left' | 'right';
    sortable?: boolean;
    /** When set, cell renders as StatusPill using `${key}Tone` for tone. */
    pill?: boolean;
    /** When set, incomplete cost cells emit cell-action on click. */
    action?: boolean;
    name?: boolean;
    hrefKey?: string;
    /** Render vs-prev delta cell; row should include `${key}Direction`. */
    delta?: boolean;
};

const props = withDefaults(
    defineProps<{
        columns: SearchableColumn[];
        rows: Record<string, string>[];
        searchPlaceholder?: string;
        searchKeys?: string[];
        titleCount?: string;
        endLabel?: string;
        /** Hide inline title count — Midfi puts count in panel title. */
        countInTitle?: boolean;
        dense?: boolean;
    }>(),
    {
        searchPlaceholder: 'Search…',
        countInTitle: false,
    },
);

const emit = defineEmits<{
    cellAction: [row: Record<string, string>, key: string];
}>();

const query = ref('');
const sortKey = ref<string | null>(null);
const sortDir = ref<'asc' | 'desc'>('desc');

const searchableKeys = computed(
    () => props.searchKeys ?? props.columns.map((column) => column.key),
);

const filteredRows = computed(() => {
    const q = query.value.trim().toLowerCase();
    let rows = props.rows;

    if (q) {
        rows = rows.filter((row) =>
            searchableKeys.value.some((key) =>
                String(row[key] ?? '')
                    .toLowerCase()
                    .includes(q),
            ),
        );
    }

    if (!sortKey.value) {
        return rows;
    }

    const key = sortKey.value;
    const dir = sortDir.value === 'asc' ? 1 : -1;

    return [...rows].sort((a, b) => {
        const av = a[key] ?? '';
        const bv = b[key] ?? '';
        const an = Number.parseFloat(String(av).replace(/[^0-9.-]/g, ''));
        const bn = Number.parseFloat(String(bv).replace(/[^0-9.-]/g, ''));

        if (Number.isFinite(an) && Number.isFinite(bn)) {
            return (an - bn) * dir;
        }

        return String(av).localeCompare(String(bv)) * dir;
    });
});

function toggleSort(column: SearchableColumn) {
    if (column.sortable === false) {
        return;
    }

    if (sortKey.value === column.key) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';

        return;
    }

    sortKey.value = column.key;
    sortDir.value = column.align === 'right' ? 'desc' : 'asc';
}

function pillTone(row: Record<string, string>, key: string): StatusPillTone {
    const tone = row[`${key}Tone`];

    if (
        tone === 'good' ||
        tone === 'watch' ||
        tone === 'bad' ||
        tone === 'neutral'
    ) {
        return tone;
    }

    return 'neutral';
}

function isIncompleteCost(row: Record<string, string>): boolean {
    return row.costResolved === '0';
}

function isActionable(
    row: Record<string, string>,
    column: SearchableColumn,
): boolean {
    return Boolean(column.action) && isIncompleteCost(row);
}

function onCellClick(row: Record<string, string>, column: SearchableColumn) {
    if (!isActionable(row, column)) {
        return;
    }

    emit('cellAction', row, column.key);
}
</script>

<template>
    <DashboardDataTableShell
        :search-placeholder="searchPlaceholder"
        :search-model="query"
        :count-label="!countInTitle && titleCount ? titleCount : undefined"
        :end-label="endLabel"
        @update:search-model="query = $event"
    >
        <div class="midfi-tblwrap overflow-x-auto">
            <table
                class="midfi-tbl"
                :class="dense ? 'midfi-tbl--dense perf-outlet-tbl' : ''"
            >
                <thead>
                    <tr>
                        <th
                            v-for="column in columns"
                            :key="column.key"
                            :class="[
                                column.align === 'right' ? 'r' : '',
                                column.sortable !== false
                                    ? 'cursor-pointer select-none'
                                    : '',
                            ]"
                            @click="toggleSort(column)"
                        >
                            {{ column.label }}
                            <span
                                v-if="sortKey === column.key"
                                class="ml-0.5"
                                >{{ sortDir === 'asc' ? '↑' : '↓' }}</span
                            >
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(row, index) in filteredRows" :key="index">
                        <td
                            v-for="column in columns"
                            :key="column.key"
                            :class="[
                                column.align === 'right' ? 'r' : '',
                                isActionable(row, column)
                                    ? 'cursor-pointer text-[var(--st-down-ink)] underline decoration-dotted underline-offset-2'
                                    : '',
                            ]"
                            @click="onCellClick(row, column)"
                        >
                            <StatusPill
                                v-if="column.pill"
                                :label="row[column.key] || '—'"
                                :tone="pillTone(row, column.key)"
                            />
                            <DeltaCell
                                v-else-if="column.delta"
                                :value="
                                    row[column.key] === '—'
                                        ? undefined
                                        : row[column.key]
                                "
                                :direction="
                                    (row[`${column.key}Direction`] as
                                        | 'up'
                                        | 'down'
                                        | 'steady'
                                        | undefined) ?? 'steady'
                                "
                            />
                            <span
                                v-else-if="
                                    column.name &&
                                    column.hrefKey &&
                                    row[column.hrefKey]
                                "
                                class="midfi-onm"
                            >
                                <Link :href="row[column.hrefKey]">
                                    {{ row[column.key] ?? '—' }}
                                </Link>
                            </span>
                            <span v-else-if="column.name" class="midfi-onm">{{
                                row[column.key] ?? '—'
                            }}</span>
                            <template v-else>
                                {{ row[column.key] ?? '—' }}
                            </template>
                        </td>
                    </tr>
                    <tr v-if="filteredRows.length === 0" class="midfi-dt-empty">
                        <td :colspan="columns.length">
                            No outlets match your search.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </DashboardDataTableShell>
</template>
