<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { computed } from 'vue';
import KpiCard from '@/components/kpi/KpiCard.vue';
import { useComparison } from '@/composables/useComparison';
import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import { metricFigureSection, metricPointsSection } from '@/lib/metric-sheet';
import { metricDefinition, metricSpark } from '@/lib/metrics';
import type { DashboardFilterState } from '@/types/dashboard';
import type { MetricData } from '@/types/generated/Shared';

/** One KPI card from the measure registry: value, change, comparison and spark line. */
const props = defineProps<{
    id: MetricId;
    metric?: MetricData | null;
    filters: DashboardFilterState;
    /** A line under the change, such as the outlet behind the figure. */
    note?: string;
    /** The page the card opens; the whole card is the link. */
    href?: string;
}>();

const definition = computed(() => metricDefinition(props.id));
const { comparison, dataFrom } = useComparison();
const spark = computed(() => ({
    ...metricSpark(props.id, props.metric, props.filters, {
        comparison: comparison.value,
        dataFrom: dataFrom.value,
    }),
    label: __(definition.value.label),
    tooltip: __(definition.value.tooltip),
    subText: props.note,
}));

/** The card in the Excel export: its figure, then its line's points. */
useExportSection(() => {
    const { metric, filters } = props;

    if (!metric || definition.value.missingMart) {
        return null;
    }

    const days = {
        start: filters.startDate,
        end: filters.endDate,
        compareStart: filters.compareStartDate || null,
        compareEnd: filters.compareEndDate || null,
    };
    const points = metricPointsSection(props.id, metric, days);

    return [
        metricFigureSection(props.id, metric, days),
        ...(points ? [points] : []),
    ];
});
</script>

<template>
    <KpiCard
        :kpi="spark"
        :href="href"
        :unavailable="
            definition.missingMart
                ? __('Data not available: :mart is missing', {
                      mart: definition.missingMart,
                  })
                : undefined
        "
    />
</template>
