<script setup lang="ts">
import MeasureTrendPanel from '@/components/measure/MeasureTrendPanel.vue';
import TopItemsShareBreakdownPanel from '@/components/menu/TopItemsShareBreakdownPanel.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import Tile from '@/components/page/Tile.vue';
import TileGrid from '@/components/page/TileGrid.vue';
import { metricDefinitions } from '@/data/metrics';
import { __ } from '@/i18n';
import { popularity } from '@/routes/menu';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type {
    TopItemRowData,
    TopItemsOutletRowData,
} from '@/types/generated/Menu';
import type { MetricData } from '@/types/generated/Shared';

/**
 * Top 10 Items' Share (hi-fi v0.1 `top-10-items-share`, HITL 17 c): the ten
 * items with the most units over the period and their share of units, the
 * same ten day by day on the trend and in the comparison period (HITL 25 a).
 * The breakdown lists the ten, with their rank in the comparison period, or
 * each outlet's share from the ten then and now. Back goes to Popularity.
 */
defineProps<{
    metric: MetricData;
    items: TopItemRowData[];
    outlets: TopItemsOutletRowData[];
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

defineOptions({
    layout: () => ({
        title: __(metricDefinitions.topItemsShare.label),
        back: popularity.url(),
    }),
});
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters />

        <TileGrid>
            <Tile size="full">
                <MeasureTrendPanel
                    id="topItemsShare"
                    :metric="metric"
                    :filters="filters"
                />
            </Tile>
            <Tile size="full">
                <TopItemsShareBreakdownPanel
                    :items="items"
                    :outlets="outlets"
                />
            </Tile>
        </TileGrid>
    </div>
</template>
