<script setup lang="ts">
import MenuEngineeringPanel from '@/components/menu/MenuEngineeringPanel.vue';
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
import type { MenuEngineeringData } from '@/types/generated/Menu';
import type { MetricData } from '@/types/generated/Shared';

type MarginKpi = 'foodCost' | 'avgSellingPrice' | 'recipeCostPerUnit';

/**
 * Menu ▸ Margin (hi-fi v0.1 `margin`): is the menu earning? Food cost, the
 * average selling price and recipe cost per unit, each opening its page,
 * then Menu Engineering.
 */
defineProps<{
    metrics: Record<MarginKpi, MetricData>;
    menuEngineering: MenuEngineeringData;
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

defineOptions({
    layout: () => ({ title: __('Margin') }),
});

const KPIS: MarginKpi[] = ['foodCost', 'avgSellingPrice', 'recipeCostPerUnit'];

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
                <MenuEngineeringPanel :engineering="menuEngineering" />
            </Tile>
        </TileGrid>
    </div>
</template>
