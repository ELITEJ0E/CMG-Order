<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { numberCell } from '@genie/ui/lib/page-export';
import { computed } from 'vue';
import KpiCard from '@/components/kpi/KpiCard.vue';
import { __ } from '@/i18n';
import { formatPercent } from '@/lib/format';

/**
 * New Outlet Performance on Growth (hi-fi v0.1): how many outlets opened in
 * the last 12 months and how they sell against a mature outlet, as a KPI
 * card beside the other two. The whole card opens the page.
 */
const props = defineProps<{
    count: number;
    vsMaturePct: number | null;
    href: string;
}>();

const label = __('New Outlet Performance');

const kpi = computed(() => ({
    label,
    value:
        props.count === 1
            ? __('1 new outlet')
            : __(':count new outlets', { count: String(props.count) }),
    tooltip: __(
        'Outlets opened in the 12 months to the end of the period, and their net sales a week against the median mature outlet.',
    ),
    trend: {
        direction: 'steady' as const,
        percentage: '',
        context:
            props.vsMaturePct === null
                ? undefined
                : __('at :pct of a mature outlet', {
                      pct: formatPercent(props.vsMaturePct, 0),
                  }),
    },
    subText: __('Opened in the last 12 months'),
}));

/** The card in the Excel export: the count, then the share of a mature outlet. */
useExportSection(() => ({
    columns: ['', ''],
    rows: [
        [
            { value: __('New outlets'), bold: true },
            numberCell(props.count, String(props.count)),
        ],
        [
            {
                value: __('Net sales a week against a mature outlet'),
                bold: true,
            },
            numberCell(props.vsMaturePct, formatPercent(props.vsMaturePct, 0)),
        ],
    ],
}));
</script>

<template>
    <KpiCard :kpi="kpi" :href="href" />
</template>
