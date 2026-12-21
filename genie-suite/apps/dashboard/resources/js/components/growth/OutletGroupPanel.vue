<script setup lang="ts">
import { computed } from 'vue';
import FigureTable from '@/components/page/FigureTable.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import { Panel } from '@/components/panel';
import { useComparison } from '@/composables/useComparison';
import { __ } from '@/i18n';
import { formatNumber, formatRinggit } from '@/lib/format';
import { changePctCell } from '@/lib/metrics';
import type { OutletGroupRowData } from '@/types/generated/Outlets';

/**
 * A Growth page's breakdown by region (hi-fi v0.1 "Same-Store Growth
 * Breakdown", "Sales per Outlet Breakdown"): how many outlets each counts,
 * its figure in both periods and the change, ranked by `rankedBy`.
 */
const props = defineProps<{
    title: string;
    rows: OutletGroupRowData[];
    outletsLabel: string;
    rankedBy: 'current' | 'change';
}>();

const { column } = useComparison();

const columns = computed<FigureColumn<OutletGroupRowData>[]>(() => [
    {
        key: 'outlets',
        label: props.outletsLabel,
        text: (row) => formatNumber(row.outletCount, 0),
        value: (row) => row.outletCount,
    },
    {
        key: 'current',
        label: __('This Period'),
        text: (row) => formatRinggit(row.current),
        value: (row) => row.current,
    },
    {
        key: 'previous',
        label: column.value,
        comparison: true,
        text: (row) => formatRinggit(row.previous),
        value: (row) => row.previous,
    },
    {
        key: 'change',
        label: __('Change'),
        change: (row) => changePctCell(row.changePct),
        value: (row) => row.changePct,
    },
]);
</script>

<template>
    <Panel :title="title">
        <FigureTable
            :rows="rows"
            :row-key="(row) => row.key"
            :name-label="__('Region')"
            :name="(row) => row.name"
            :columns="columns"
            :ranked-by="{ key: rankedBy, direction: 'desc' }"
            :row-noun="__('Regions')"
        />
    </Panel>
</template>
