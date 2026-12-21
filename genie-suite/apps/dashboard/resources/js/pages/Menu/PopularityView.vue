<script setup lang="ts">
import MoversCard from '@/components/dashboard/MoversCard.vue';
import MetricCard from '@/components/page/MetricCard.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import Tile from '@/components/page/Tile.vue';
import TileGrid from '@/components/page/TileGrid.vue';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { __ } from '@/i18n';
import { measurePath } from '@/lib/measure-page';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type { MenuMoverRowData } from '@/types/generated/Menu';
import type { MetricData } from '@/types/generated/Shared';

type PopularityKpi = 'unitsSold' | 'topItemsShare';

/**
 * Menu ▸ Popularity (hi-fi v0.1 `popularity`): is the menu selling? Units
 * sold and Top 10 Items' Share, each opening its page, then the items gaining
 * and losing share of units. Items with No Sales waits for a menu list
 * (HITL 17 b).
 */
defineProps<{
    metrics: Record<PopularityKpi, MetricData>;
    movers: Record<'rising' | 'falling', MenuMoverRowData[]>;
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

defineOptions({
    layout: () => ({ title: __('Popularity') }),
});

const KPIS: PopularityKpi[] = ['unitsSold', 'topItemsShare'];

const { href } = useDashboardFilters();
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
            <Tile size="full">
                <MoversCard :movers="movers" />
            </Tile>
        </TileGrid>
    </div>
</template>
