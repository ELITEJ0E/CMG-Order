<script setup lang="ts">
import { computed } from 'vue';
import BreakdownTablePanel from '@/components/measure/BreakdownTablePanel.vue';
import type { SegmentLabels } from '@/components/measure/BreakdownTablePanel.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import { metricDefinitions } from '@/data/metrics';
import { __ } from '@/i18n';
import type { Better } from '@/lib/change-status';
import {
    formatNumber,
    formatPercent,
    formatRinggit,
    formatSignedPercent,
} from '@/lib/format';
import { changeCell, formatMetric } from '@/lib/metrics';
import type {
    LiabilityRowData,
    RewardCostRowData,
    SalesShareRowData,
    UpliftRowData,
} from '@/types/generated/Rewards';

export type RewardMeasureId =
    | 'memberSalesShare'
    | 'memberAovUplift'
    | 'rewardCost'
    | 'pointsOutstanding';

type Dimension = 'outlets' | 'tiers';

type Rows<T> = Partial<Record<Dimension, T[]>>;

export type RewardBreakdowns = Rows<
    SalesShareRowData | UpliftRowData | RewardCostRowData | LiabilityRowData
>;

/**
 * A Rewards measure's breakdown (hi-fi v0.1 `member-sales-share`,
 * `member-vs-non-member-order-value`, `reward-cost`, `points-outstanding`):
 * the measure by outlet or by tier, with the columns the prototype draws.
 * Its measure page and its My Dashboard card draw it alike.
 */
const props = defineProps<{
    measure: RewardMeasureId;
    breakdowns: RewardBreakdowns;
}>();

const LABELS: Record<Dimension, SegmentLabels> = {
    outlets: { label: 'Outlets', noun: 'Outlets', column: 'Outlet' },
    tiers: { label: 'Tiers', noun: 'Tiers', column: 'Tier' },
};

const pointsChange = (
    current: number | null | undefined,
    previous: number | null | undefined,
    better: Better = 'higher',
) => changeCell('percent', current, previous, better);

const SALES_SHARE: FigureColumn<SalesShareRowData>[] = [
    {
        key: 'memberNet',
        label: __('Member Net Sales'),
        text: (row) => formatRinggit(row.memberNetSales),
        value: (row) => row.memberNetSales,
    },
    {
        key: 'share',
        label: __('Share'),
        text: (row) => formatPercent(row.sharePct),
        value: (row) => row.sharePct,
    },
    {
        key: 'rate',
        label: __('This Period'),
        text: (row) => formatPercent(row.ratePct),
        value: (row) => row.ratePct,
    },
    {
        key: 'previousRate',
        label: __('Previous Period'),
        text: (row) => formatPercent(row.previousRatePct),
        value: (row) => row.previousRatePct,
        comparison: true,
    },
    {
        key: 'change',
        label: __('Change'),
        change: (row) => pointsChange(row.ratePct, row.previousRatePct),
        value: (row) =>
            row.ratePct === null || row.previousRatePct === null
                ? null
                : row.ratePct - row.previousRatePct,
    },
];

const UPLIFT: FigureColumn<UpliftRowData>[] = [
    {
        key: 'memberValue',
        label: __('Member Order Value'),
        text: (row) => formatRinggit(row.memberOrderValue),
        value: (row) => row.memberOrderValue,
    },
    {
        key: 'nonMemberValue',
        label: __('Non-Member Order Value'),
        text: (row) => formatRinggit(row.nonMemberOrderValue),
        value: (row) => row.nonMemberOrderValue,
    },
    {
        key: 'uplift',
        label: __('Uplift'),
        text: (row) => formatSignedPercent(row.upliftPct),
        value: (row) => row.upliftPct,
    },
    {
        key: 'change',
        label: __('Change'),
        change: (row) => pointsChange(row.upliftPct, row.previousUpliftPct),
        value: (row) =>
            row.upliftPct === null || row.previousUpliftPct === null
                ? null
                : row.upliftPct - row.previousUpliftPct,
    },
];

const REWARD_COST: FigureColumn<RewardCostRowData>[] = [
    {
        key: 'points',
        label: __('Points Redeemed'),
        text: (row) => formatNumber(row.pointsRedeemed),
        value: (row) => row.pointsRedeemed,
    },
    {
        key: 'rewardValue',
        label: __('Reward Value'),
        text: (row) => formatRinggit(Math.round(row.rewardValue)),
        value: (row) => row.rewardValue,
    },
    {
        key: 'memberNet',
        label: __('Member Net Sales'),
        text: (row) => formatRinggit(Math.round(row.memberNetSales)),
        value: (row) => row.memberNetSales,
    },
    {
        key: 'cost',
        label: __('Reward Cost'),
        text: (row) => formatMetric('rewardCost', row.costPct),
        value: (row) => row.costPct,
    },
    {
        key: 'change',
        label: __('Change'),
        change: (row) =>
            pointsChange(row.costPct, row.previousCostPct, 'lower'),
        value: (row) =>
            row.costPct === null || row.previousCostPct === null
                ? null
                : row.costPct - row.previousCostPct,
    },
];

const LIABILITY: FigureColumn<LiabilityRowData>[] = [
    {
        key: 'value',
        label: __('Value'),
        text: (row) => formatRinggit(Math.round(row.value)),
    },
    {
        key: 'share',
        label: __('Share of Liability'),
        text: (row) => formatPercent(row.sharePct),
    },
    {
        key: 'points',
        label: __('Points'),
        text: (row) => formatNumber(row.points),
    },
    {
        key: 'change',
        label: __('Change'),
        change: (row) =>
            changeCell('currency', row.value, row.previousValue, 'lower'),
    },
];

const title = computed(() =>
    __(':measure Breakdown', {
        measure: __(metricDefinitions[props.measure].label),
    }),
);

/** The breakdown's rows as the measure's own row type. */
function rowsOf<T>(): Rows<T> {
    return props.breakdowns as Rows<T>;
}
</script>

<template>
    <BreakdownTablePanel
        v-if="measure === 'memberSalesShare'"
        :title="title"
        :breakdowns="rowsOf<SalesShareRowData>()"
        :labels="LABELS"
        :columns="SALES_SHARE"
        :ranked-by="{ key: 'memberNet', direction: 'desc' }"
        remember-as="memberSalesShare"
    />
    <BreakdownTablePanel
        v-else-if="measure === 'memberAovUplift'"
        :title="title"
        :breakdowns="rowsOf<UpliftRowData>()"
        :labels="LABELS"
        :columns="UPLIFT"
        remember-as="memberAovUplift"
    />
    <BreakdownTablePanel
        v-else-if="measure === 'rewardCost'"
        :title="title"
        :breakdowns="rowsOf<RewardCostRowData>()"
        :labels="LABELS"
        :columns="REWARD_COST"
        :ranked-by="{ key: 'points', direction: 'desc' }"
        remember-as="rewardCost"
    />
    <BreakdownTablePanel
        v-else
        :title="title"
        :breakdowns="rowsOf<LiabilityRowData>()"
        :labels="LABELS"
        :columns="LIABILITY"
        :sortable="false"
        remember-as="pointsOutstanding"
        empty-message="No points outstanding."
    />
</template>
