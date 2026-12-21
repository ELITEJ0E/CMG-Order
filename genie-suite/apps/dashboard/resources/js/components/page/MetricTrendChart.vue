<script setup lang="ts">
import { computed } from 'vue';
import FiguresTrendChart from '@/components/page/FiguresTrendChart.vue';
import type { MetricId } from '@/data/metrics';
import { statusColor, trendStatus } from '@/lib/change-status';
import { metricDefinition, metricTrend } from '@/lib/metrics';
import type { DashboardFilterState } from '@/types/dashboard';
import type { MetricData } from '@/types/generated/Shared';

/**
 * One measure through the period against the comparison period, or why it
 * cannot be drawn. The body of a trend card: `MetricTrendPanel` puts it under
 * a title, `MeasureTrendPanel` under the period's figure. A detail's trend,
 * with several figures, uses `FiguresTrendChart` itself. The line takes the
 * status of the period's change, the one printed above it (hi-fi v1.2): green
 * or red past the threshold, grey within it.
 */
const props = defineProps<{
    id: MetricId;
    metric?: MetricData | null;
    filters: DashboardFilterState;
}>();

const color = computed(() =>
    statusColor(
        trendStatus(
            metricTrend(props.id, props.metric),
            metricDefinition(props.id).better,
        ),
    ),
);
</script>

<template>
    <FiguresTrendChart :figures="[{ id, metric, color }]" :filters="filters" />
</template>
