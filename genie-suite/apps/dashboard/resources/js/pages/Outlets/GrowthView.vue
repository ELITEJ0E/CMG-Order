<script setup lang="ts">
import OutletRankingCard from '@/components/dashboard/OutletRankingCard.vue';
import type { RankBy } from '@/components/dashboard/OutletRankingCard.vue';
import NewOutletsCard from '@/components/growth/NewOutletsCard.vue';
import MetricCard from '@/components/page/MetricCard.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import Tile from '@/components/page/Tile.vue';
import TileGrid from '@/components/page/TileGrid.vue';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { __ } from '@/i18n';
import { measurePath } from '@/lib/measure-page';
import { newOutletPerformance } from '@/routes/outlets';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type {
    NewOutletsSummaryData,
    OutletRankingData,
} from '@/types/generated/Outlets';
import type { MetricData } from '@/types/generated/Shared';

/**
 * Outlets ▸ Growth (hi-fi v0.1 `growth`): is the estate growing, and is it
 * growing in the outlets it already had? Same-store growth, sales per
 * outlet and how the new outlets are doing, each opening its own page, then
 * the outlets ranked on net sales.
 */
defineProps<{
    metrics: Record<'sameStoreGrowth' | 'salesPerOutlet', MetricData>;
    newOutlets: NewOutletsSummaryData;
    outletRanking: Record<RankBy, OutletRankingData>;
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

defineOptions({
    layout: () => ({ title: __('Growth') }),
});

const KPIS = ['sameStoreGrowth', 'salesPerOutlet'] as const;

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
            <Tile size="kpi">
                <NewOutletsCard
                    :count="newOutlets.count"
                    :vs-mature-pct="newOutlets.vsMaturePct"
                    :href="href(newOutletPerformance.url())"
                />
            </Tile>
            <Tile size="full">
                <OutletRankingCard :ranking="outletRanking" />
            </Tile>
        </TileGrid>
    </div>
</template>
