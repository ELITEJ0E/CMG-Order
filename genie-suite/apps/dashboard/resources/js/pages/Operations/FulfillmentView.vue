<script setup lang="ts">
import OperationsBoard from '@/components/operations/OperationsBoard.vue';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type { OutletOperationsRowData } from '@/types/generated/Outlets';
import type { MetricData } from '@/types/generated/Shared';

/** Operations › Fulfillment (IA v0.3): are outlets getting orders right? */
defineProps<{
    metrics: Record<
        'fulfillmentRate' | 'cancellationRate' | 'refundRate',
        MetricData
    >;
    outlets: OutletOperationsRowData[];
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();
</script>

<template>
    <OperationsBoard
        table="rate"
        :metrics="metrics"
        :outlets="outlets"
        :filters="filters"
    />
</template>
