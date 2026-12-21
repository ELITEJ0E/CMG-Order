<script setup lang="ts">
import OutletGroupPanel from '@/components/growth/OutletGroupPanel.vue';
import SameStoreTrendPanel from '@/components/growth/SameStoreTrendPanel.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import Tile from '@/components/page/Tile.vue';
import TileGrid from '@/components/page/TileGrid.vue';
import { metricDefinitions } from '@/data/metrics';
import { __ } from '@/i18n';
import { growth } from '@/routes/outlets';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type { OutletGroupRowData } from '@/types/generated/Outlets';
import type { MetricData, TrendInterval } from '@/types/generated/Shared';

/**
 * Same-Store Growth's page (hi-fi v1.2 `same-store-growth`): the Trend, the
 * period's growth against its comparison over the outlets that traded
 * through both, slice by slice; then the growth by region. Back goes to
 * Growth.
 */
defineProps<{
    metric: MetricData;
    /** The counted outlets' net sales on the Trend's points. */
    sameStoreNet: MetricData;
    /** The Trend's intervals for the period. */
    intervals: TrendInterval[];
    outletsCounted: number;
    outletsSelling: number;
    byRegion: OutletGroupRowData[];
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

defineOptions({
    layout: () => ({
        title: __(metricDefinitions.sameStoreGrowth.label),
        back: growth.url(),
    }),
});
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters />

        <TileGrid>
            <Tile size="full">
                <SameStoreTrendPanel
                    :metric="metric"
                    :net="sameStoreNet"
                    :intervals="intervals"
                    :outlets-counted="outletsCounted"
                    :outlets-selling="outletsSelling"
                    :filters="filters"
                />
            </Tile>
            <Tile size="full">
                <OutletGroupPanel
                    :title="__('Same-Store Growth Breakdown')"
                    :rows="byRegion"
                    :outlets-label="__('Outlets Counted')"
                    ranked-by="change"
                />
            </Tile>
        </TileGrid>
    </div>
</template>
