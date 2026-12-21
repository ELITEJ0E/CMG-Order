<script setup lang="ts">
import { computed } from 'vue';
import FigureTable from '@/components/page/FigureTable.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import { Panel } from '@/components/panel';
import { __ } from '@/i18n';
import { formatNumber, formatPercent, formatRinggit } from '@/lib/format';
import { daypartHours } from '@/lib/hours';
import { changePctCell } from '@/lib/metrics';
import { MIX_PAGES } from '@/lib/mix';
import type { MixLens } from '@/lib/mix';
import type { MixSegmentRowData } from '@/types/generated/Sales';

/**
 * A mix page's first card (hi-fi v0.1 "Channels"): each segment's share of
 * net sales as a bar behind its name, then its net sales, orders, AOV and
 * change. Channels add gross profit and margin; a channel or an order type
 * names its busiest daypart, a daypart its top order type. Dayparts keep the
 * day's order; the rest rank by net sales.
 */
const props = defineProps<{
    lens: MixLens;
    segments: MixSegmentRowData[];
}>();

const page = computed(() => MIX_PAGES[props.lens]);

/** A daypart with its hours: "Dinner (6pm – 10pm)". */
function withHours(daypart: string): string {
    const hours = daypartHours(daypart);

    return hours ? `${__(daypart)} (${hours})` : daypart;
}

const columns = computed<FigureColumn<MixSegmentRowData>[]>(() => [
    {
        key: 'share',
        label: __('Share'),
        text: (row) => formatPercent(row.sharePct),
        value: (row) => row.sharePct,
    },
    {
        key: 'netSales',
        label: __('Net Sales'),
        text: (row) => formatRinggit(row.netSales),
        value: (row) => row.netSales,
    },
    ...(props.lens === 'channel'
        ? [
              {
                  key: 'grossProfit',
                  label: __('Gross Profit'),
                  text: (row: MixSegmentRowData) =>
                      formatRinggit(row.grossProfit),
                  value: (row: MixSegmentRowData) => row.grossProfit,
              },
              {
                  key: 'grossMargin',
                  label: __('Gross Margin %'),
                  text: (row: MixSegmentRowData) =>
                      formatPercent(row.grossMarginPct),
                  value: (row: MixSegmentRowData) => row.grossMarginPct,
              },
          ]
        : []),
    {
        key: 'orders',
        label: __('Orders'),
        text: (row) => formatNumber(row.orders, 0),
        value: (row) => row.orders,
    },
    {
        key: 'aov',
        label: __('AOV'),
        text: (row) => formatRinggit(row.aov),
        value: (row) => row.aov,
    },
    {
        key: 'change',
        label: __('Change'),
        change: (row) => changePctCell(row.changePct),
        value: (row) => row.changePct,
    },
    ...(page.value.top
        ? [
              {
                  key: 'top',
                  label: __(page.value.top),
                  align: 'start' as const,
                  text: (row: MixSegmentRowData) =>
                      row.top === null
                          ? '—'
                          : props.lens === 'daypart'
                            ? __(row.top)
                            : withHours(row.top),
              },
          ]
        : []),
]);
</script>

<template>
    <Panel :title="__(page.title)">
        <FigureTable
            :rows="segments"
            :row-key="(row) => row.key"
            :name-label="__(page.segment)"
            :name="(row) => (lens === 'daypart' ? __(row.name) : row.name)"
            :size="(row) => row.sharePct"
            :columns="columns"
            :ranked-by="
                lens === 'daypart'
                    ? undefined
                    : { key: 'netSales', direction: 'desc' }
            "
            :limit="0"
            :row-noun="__(page.title)"
        />
    </Panel>
</template>
