<script setup lang="ts">
import FigureTable from '@/components/page/FigureTable.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import { Panel, TipLabel } from '@/components/panel';
import { __ } from '@/i18n';
import { cellStatus } from '@/lib/change-status';
import {
    formatCompactCurrency,
    formatNumber,
    formatPercent,
} from '@/lib/format';
import { changePctCell } from '@/lib/metrics';
import type { RecencyBandData } from '@/types/generated/Members';

/**
 * Recency Distribution (hi-fi v1.2 `members-at-risk`): the members in each
 * band as of the end of the period, from Active to Dormant, with their share,
 * usual monthly spend, change and members through the period. The bands are
 * the customer data platform's, by each member's own usual gap between
 * orders, each rule a tip on its dotted name; At Risk, the page's band, is
 * set bold. The rows keep their order.
 */
defineProps<{
    bands: RecencyBandData[];
}>();

const BANDS: Record<string, { label: string; rule: string }> = {
    active: { label: 'Active', rule: 'Up to 2× their usual gap' },
    lapsing: { label: 'Lapsing', rule: '2–3× their usual gap' },
    at_risk: { label: 'At Risk', rule: '3–4× their usual gap' },
    dormant: {
        label: 'Dormant',
        rule: 'Over 4× their usual gap, or 180 days',
    },
};

/** A band's change in members: only Active growing is good. */
function bandChange(row: RecencyBandData) {
    return changePctCell(
        row.changePct,
        row.key === 'active' ? 'higher' : 'lower',
    );
}

const columns: FigureColumn<RecencyBandData>[] = [
    {
        key: 'members',
        label: __('Members'),
        text: (row) => formatNumber(row.members),
    },
    {
        key: 'share',
        label: __('Share'),
        text: (row) => formatPercent(row.sharePct),
    },
    {
        key: 'spend',
        label: __('Usual Monthly Spend'),
        text: (row) => formatCompactCurrency(row.usualMonthlySpend),
    },
    {
        key: 'change',
        label: __('Change'),
        change: (row) => bandChange(row),
    },
    {
        key: 'trend',
        label: __('Trend'),
        spark: (row) => row.trend,
        sparkStatus: (row) => cellStatus(bandChange(row)),
    },
];
</script>

<template>
    <Panel :title="__('Recency Distribution')">
        <FigureTable
            :rows="bands"
            :row-key="(row) => row.key"
            :name-label="__('Band')"
            :name="(row) => __(BANDS[row.key]?.label ?? row.key)"
            :emphasis="(row) => row.key === 'at_risk'"
            :size="(row) => row.members"
            :columns="columns"
            :sortable="false"
            :limit="0"
        >
            <template #name="{ row }">
                <TipLabel
                    v-if="BANDS[row.key]"
                    :tip="__(BANDS[row.key].rule)"
                    >{{ __(BANDS[row.key].label) }}</TipLabel
                >
                <template v-else>{{ row.key }}</template>
            </template>
        </FigureTable>
    </Panel>
</template>
