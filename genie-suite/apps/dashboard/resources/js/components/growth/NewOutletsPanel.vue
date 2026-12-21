<script setup lang="ts">
import { computed } from 'vue';
import FigureTable from '@/components/page/FigureTable.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import { Panel } from '@/components/panel';
import { useDetailPreview } from '@/composables/useDetailPreview';
import { __ } from '@/i18n';
import {
    formatDay,
    formatNumber,
    formatPercent,
    formatRinggit,
} from '@/lib/format';
import { changePctCell } from '@/lib/metrics';
import type { NewOutletRowData } from '@/types/generated/Outlets';

/**
 * New Outlets (hi-fi v0.1 `new-outlet-performance`): each outlet opened in
 * the last 12 months, its weekly net sales, how far along a mature outlet it
 * is and its change, newest first.
 */
defineProps<{
    outlets: NewOutletRowData[];
}>();

const { previewHref } = useDetailPreview();

const columns = computed<FigureColumn<NewOutletRowData>[]>(() => [
    {
        key: 'opened',
        label: __('Opened'),
        text: (row) => formatDay(row.opened),
        value: (row) => Date.parse(row.opened),
    },
    {
        key: 'weeks',
        label: __('Weeks Open'),
        text: (row) => formatNumber(row.weeksOpen, 0),
        value: (row) => row.weeksOpen,
    },
    {
        key: 'perWeek',
        label: __('Net Sales per Week'),
        text: (row) => formatRinggit(row.netSalesPerWeek),
        value: (row) => row.netSalesPerWeek,
    },
    {
        key: 'vsMature',
        label: __('vs Mature Outlet'),
        text: (row) => formatPercent(row.vsMaturePct, 0),
        value: (row) => row.vsMaturePct,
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
    <Panel :title="__('New Outlets')">
        <FigureTable
            :rows="outlets"
            :row-key="(row) => row.key"
            :name-label="__('Outlet')"
            :name="(row) => row.name"
            :href="
                (row) => previewHref({ kind: 'outlet', key: row.key }, row.name)
            "
            opens-preview
            :columns="columns"
            :ranked-by="{ key: 'opened', direction: 'desc' }"
            :row-noun="__('Outlets')"
        />
    </Panel>
</template>
