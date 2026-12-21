<script setup lang="ts">
import OutletGroupPanel from '@/components/growth/OutletGroupPanel.vue';
import MeasureTrendPanel from '@/components/measure/MeasureTrendPanel.vue';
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
import type { MetricData } from '@/types/generated/Shared';

/**
 * Sales per Outlet's page (hi-fi v0.1 `sales-per-outlet`): net sales per
 * outlet that sold, through the period against the comparison, then by
 * region. Back goes to Growth.
 */
defineProps<{
    metric: MetricData;
    byRegion: OutletGroupRowData[];
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

defineOptions({
    layout: () => ({
        title: __(metricDefinitions.salesPerOutlet.label),
        back: growth.url(),
    }),
});
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters />

        <TileGrid>
            <Tile size="full">
                <MeasureTrendPanel
                    id="salesPerOutlet"
                    :metric="metric"
                    :filters="filters"
                />
            </Tile>
            <Tile size="full">
                <OutletGroupPanel
                    :title="__('Sales per Outlet Breakdown')"
                    :rows="byRegion"
                    :outlets-label="__('Outlets')"
                    ranked-by="current"
                />
            </Tile>
        </TileGrid>
    </div>
</template>
