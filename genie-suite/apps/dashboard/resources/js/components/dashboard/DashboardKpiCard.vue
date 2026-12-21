<script setup lang="ts">
import { KpiNoDataCard } from '@genie/ui/components/kpi';
import type { FunctionalComponent, SVGAttributes } from 'vue';
import KpiGaugeCard from '@/components/dashboard/KpiGaugeCard.vue';
import KpiSplitCard from '@/components/dashboard/KpiSplitCard.vue';
import KpiCard from '@/components/kpi/KpiCard.vue';
import type {
    DashboardKpiCardKind,
    KpiGaugeData,
    KpiSparkData,
    KpiSplitData,
} from '@/types/dashboard';

defineProps<{
    kind: DashboardKpiCardKind;
    label: string;
    tooltip: string;
    isEmpty?: boolean;
    emptyMessage?: string;
    emptyIcon?: FunctionalComponent<SVGAttributes>;
    spark?: KpiSparkData;
    gauge?: KpiGaugeData;
    split?: KpiSplitData;
}>();
</script>

<template>
    <div class="h-auto min-h-[var(--dg-row)] w-full max-w-full min-w-0">
        <KpiNoDataCard
            v-if="isEmpty"
            :key="'empty'"
            :label="label"
            :tooltip="tooltip"
            title="No data"
            :message="emptyMessage ?? 'No transactions recorded.'"
            :icon="emptyIcon ?? spark?.icon"
            :tooltip-label="`About ${label}`"
        />
        <KpiCard
            v-else-if="kind === 'spark' && spark"
            :key="'spark'"
            :kpi="spark"
        />
        <KpiGaugeCard
            v-else-if="kind === 'gauge' && gauge"
            :key="'gauge'"
            :kpi="gauge"
        />
        <KpiSplitCard
            v-else-if="kind === 'split' && split"
            :key="'split'"
            :kpi="split"
        />
    </div>
</template>
