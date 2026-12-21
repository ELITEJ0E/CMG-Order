<script setup lang="ts">
import { computed } from 'vue';
import FigureTable from '@/components/page/FigureTable.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { Panel } from '@/components/panel';
import { useDetailPreview } from '@/composables/useDetailPreview';
import { useRememberedState } from '@/composables/useRememberedState';
import { metricDefinitions } from '@/data/metrics';
import { __ } from '@/i18n';
import { formatNumber, formatPercent } from '@/lib/format';
import { changeCell } from '@/lib/metrics';
import type {
    TopItemRowData,
    TopItemsOutletRowData,
} from '@/types/generated/Menu';

type Dimension = 'items' | 'outlets';

/**
 * Top 10 Items' Share Breakdown (hi-fi v0.1 `top-10-items-share`): the ten
 * items with their rank in the comparison period, or each outlet's share
 * from the ten then and now. Its measure page and its My Dashboard card
 * draw it alike.
 */
defineProps<{
    items: TopItemRowData[];
    outlets: TopItemsOutletRowData[];
}>();

const view = useRememberedState<{ dimension: Dimension }>(
    { dimension: 'items' },
    'top-items-share:breakdown',
);

const { previewHref } = useDetailPreview();

const itemColumns: FigureColumn<TopItemRowData>[] = [
    {
        key: 'category',
        label: __('Category'),
        align: 'start',
        text: (row) => row.category,
    },
    {
        key: 'subcategory',
        label: __('Sub-category'),
        align: 'start',
        text: (row) => row.subcategory,
    },
    {
        key: 'rank',
        label: __('Rank'),
        text: (row) => formatNumber(row.rank),
        value: (row) => row.rank,
    },
    {
        key: 'units',
        label: __('Units'),
        text: (row) => formatNumber(row.units),
        value: (row) => row.units,
    },
    {
        key: 'share',
        label: __('Share'),
        text: (row) => formatPercent(row.sharePct),
        value: (row) => row.sharePct,
    },
    {
        key: 'previousRank',
        label: __('Previous Rank'),
        comparison: true,
        // Not in the comparison period's menu at all: no rank to show.
        text: (row) =>
            row.previousRank === null ? '–' : formatNumber(row.previousRank),
        value: (row) => row.previousRank,
    },
];

const outletColumns: FigureColumn<TopItemsOutletRowData>[] = [
    {
        key: 'topUnits',
        label: __('Top 10 Units'),
        text: (row) => formatNumber(row.topUnits),
        value: (row) => row.topUnits,
    },
    {
        key: 'share',
        label: __('This Period'),
        text: (row) => formatPercent(row.sharePct),
        value: (row) => row.sharePct,
    },
    {
        key: 'previous',
        label: __('Previous Period'),
        comparison: true,
        text: (row) => formatPercent(row.previousSharePct),
        value: (row) => row.previousSharePct,
    },
    {
        key: 'change',
        label: __('Change'),
        change: (row) =>
            changeCell(
                'percent',
                row.sharePct,
                row.previousSharePct,
                metricDefinitions.topItemsShare.better,
            ),
        value: (row) =>
            row.previousSharePct === null
                ? null
                : row.sharePct - row.previousSharePct,
    },
];

const dimensionOptions = computed(() => [
    { value: 'items' as const, label: __('Items') },
    { value: 'outlets' as const, label: __('Outlets') },
]);
</script>

<template>
    <Panel
        :title="
            __(':measure Breakdown', {
                measure: __(metricDefinitions.topItemsShare.label),
            })
        "
    >
        <template #actions>
            <SegmentedSwitch
                v-model="view.dimension"
                :aria-label="__('Break down by')"
                :options="dimensionOptions"
            />
        </template>
        <FigureTable
            v-if="view.dimension === 'items'"
            key="items"
            :rows="items"
            :row-key="(row) => row.key"
            :name-label="__('Item')"
            :name="(row) => row.name"
            :href="
                (row) => previewHref({ kind: 'item', key: row.key }, row.name)
            "
            opens-preview
            :columns="itemColumns"
            :ranked-by="{ key: 'units', direction: 'desc' }"
            :limit="0"
            :row-noun="__('Items')"
        />
        <FigureTable
            v-else
            key="outlets"
            :rows="outlets"
            :row-key="(row) => row.key"
            :name-label="__('Outlet')"
            :name="(row) => row.name"
            :href="
                (row) => previewHref({ kind: 'outlet', key: row.key }, row.name)
            "
            opens-preview
            :columns="outletColumns"
            :ranked-by="{ key: 'share', direction: 'desc' }"
            :row-noun="__('Outlets')"
        />
    </Panel>
</template>
