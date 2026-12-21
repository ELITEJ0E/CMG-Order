<script setup lang="ts">
import { computed } from 'vue';
import MetricTrendChart from '@/components/page/MetricTrendChart.vue';
import { Panel } from '@/components/panel';
import type { MetricId } from '@/data/metrics';
import { metricDefinition } from '@/lib/metrics';
import type { DashboardFilterState } from '@/types/dashboard';
import type { MetricData } from '@/types/generated/Shared';

/**
 * The trend under a row of KPI tabs: the selected measure through the period,
 * against the comparison period.
 */
const props = defineProps<{
    id: MetricId;
    metric?: MetricData | null;
    filters: DashboardFilterState;
    description?: string;
}>();

const definition = computed(() => metricDefinition(props.id));
</script>

<template>
    <Panel :title="`${definition.label} Trend`" :description="description">
        <MetricTrendChart :id="id" :metric="metric" :filters="filters" />
    </Panel>
</template>
