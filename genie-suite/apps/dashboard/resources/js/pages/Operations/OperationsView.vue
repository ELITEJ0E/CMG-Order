<script setup lang="ts">
import OperationsBoard from '@/components/operations/OperationsBoard.vue';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type { OutletOperationsRowData } from '@/types/generated/Outlets';
import type { MetricData } from '@/types/generated/Shared';

/** Operations › Performance (IA v0.3): are outlets serving fast? */
defineProps<{
    metrics: Record<'prepTime' | 'serveTime' | 'deliveryTime', MetricData>;
    outlets: OutletOperationsRowData[];
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();
</script>

<template>
    <OperationsBoard
        table="time"
        :metrics="metrics"
        :outlets="outlets"
        :filters="filters"
    />
</template>
