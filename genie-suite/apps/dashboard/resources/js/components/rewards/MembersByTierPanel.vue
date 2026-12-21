<script setup lang="ts">
import FigureTable from '@/components/page/FigureTable.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import { Panel } from '@/components/panel';
import { __ } from '@/i18n';
import { formatNumber, formatPercent, formatRinggit } from '@/lib/format';
import type { TierRowData } from '@/types/generated/Rewards';

/**
 * Members by Tier (hi-fi v0.1 `#rewards`): each tier's members and share of
 * the base, its share of member sales, and what its members' rewards cost
 * against the tier's sales. Tiers keep the programme's order up the ladder,
 * so the table does not sort.
 */
defineProps<{
    tiers: TierRowData[];
}>();

const COLUMNS: FigureColumn<TierRowData>[] = [
    {
        key: 'members',
        label: __('Members'),
        text: (row) => formatNumber(row.members),
    },
    {
        key: 'baseShare',
        label: __('Share of Base'),
        text: (row) => formatPercent(row.baseSharePct),
    },
    {
        key: 'salesShare',
        label: __('Share of Sales'),
        text: (row) => formatPercent(row.salesSharePct),
    },
    {
        key: 'rewardCost',
        label: __('Reward Cost'),
        text: (row) =>
            row.rewardCostPct === null
                ? formatRinggit(Math.round(row.rewardCost))
                : __(':cost (:share of tier sales)', {
                      cost: formatRinggit(Math.round(row.rewardCost)),
                      share: formatPercent(row.rewardCostPct),
                  }),
    },
];
</script>

<template>
    <Panel :title="__('Members by Tier')">
        <FigureTable
            :rows="tiers"
            :row-key="(row) => row.key"
            :name-label="__('Tier')"
            :name="(row) => row.name"
            :columns="COLUMNS"
            :sortable="false"
        />
    </Panel>
</template>
