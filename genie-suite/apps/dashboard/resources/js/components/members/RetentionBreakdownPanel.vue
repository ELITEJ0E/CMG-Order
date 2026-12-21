<script setup lang="ts">
import BreakdownTablePanel from '@/components/measure/BreakdownTablePanel.vue';
import type { SegmentLabels } from '@/components/measure/BreakdownTablePanel.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import { __ } from '@/i18n';
import { formatNumber, formatPercent } from '@/lib/format';
import { changeCell } from '@/lib/metrics';
import type { RetentionRowData } from '@/types/generated/Members';

type Dimension = 'outlets' | 'joined-through';

/**
 * Member Retention Rate Breakdown (hi-fi v0.1 `member-retention-rate`): by
 * outlet or by the channel members joined through, the members Active a
 * year before the end of the period, how many still are, the rate and its
 * change in points. Most members a year ago first; outlets open their
 * slide-in.
 */
defineProps<{
    breakdowns: Partial<Record<Dimension, RetentionRowData[]>>;
}>();

const LABELS: Record<Dimension, SegmentLabels> = {
    outlets: { label: 'Outlets', noun: 'Outlets', column: 'Outlet' },
    'joined-through': {
        label: 'Joined Through',
        noun: 'Channels',
        column: 'Channel',
    },
};

const columns: FigureColumn<RetentionRowData>[] = [
    {
        key: 'cohort',
        label: __('Members a Year Ago'),
        text: (row) => formatNumber(row.membersYearAgo),
        value: (row) => row.membersYearAgo,
    },
    {
        key: 'still',
        label: __('Still Active'),
        text: (row) => formatNumber(row.stillActive),
        value: (row) => row.stillActive,
    },
    {
        key: 'rate',
        label: __('Retention Rate'),
        text: (row) => formatPercent(row.ratePct),
        value: (row) => row.ratePct,
    },
    {
        key: 'change',
        label: __('Change'),
        change: (row) =>
            changeCell('percent', row.ratePct, row.previousRatePct),
        value: (row) =>
            row.previousRatePct === null
                ? null
                : row.ratePct - row.previousRatePct,
    },
];
</script>

<template>
    <BreakdownTablePanel
        :title="__('Member Retention Rate Breakdown')"
        :breakdowns="breakdowns"
        :labels="LABELS"
        :columns="columns"
        :ranked-by="{ key: 'cohort', direction: 'desc' }"
        remember-as="memberRetentionRate"
        :empty-message="__('No members were active a year before.')"
    />
</template>
