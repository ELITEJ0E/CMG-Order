<script setup lang="ts">
import MixCard from '@/components/mix/MixCard.vue';
import MetricCard from '@/components/page/MetricCard.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import Tile from '@/components/page/Tile.vue';
import TileGrid from '@/components/page/TileGrid.vue';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { measurePath } from '@/lib/measure-page';
import type { MixLens } from '@/lib/mix';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type { MixRowData } from '@/types/generated/Sales';
import type { MetricData } from '@/types/generated/Shared';

/**
 * Sales (IA v0.3): did we grow, and why? The four trading measures, then net
 * sales by channel, order type, daypart and payment method.
 */
defineProps<{
    metrics: Record<'netSales' | 'grossProfit' | 'orders' | 'aov', MetricData>;
    mixes: Record<MixLens, MixRowData[]>;
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

const { href } = useDashboardFilters();

const KPIS = ['netSales', 'grossProfit', 'orders', 'aov'] as const;

/** The four mix cards, in the prototype's order. */
const MIXES: MixLens[] = ['channel', 'order-type', 'daypart', 'payment-method'];
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters />

        <TileGrid>
            <Tile v-for="id in KPIS" :key="id" size="kpi">
                <MetricCard
                    :id="id"
                    :metric="metrics[id]"
                    :filters="filters"
                    :href="href(measurePath(id)!)"
                />
            </Tile>

            <Tile v-for="lens in MIXES" :key="lens" size="panel">
                <MixCard :lens="lens" :rows="mixes[lens]" />
            </Tile>
        </TileGrid>
    </div>
</template>
