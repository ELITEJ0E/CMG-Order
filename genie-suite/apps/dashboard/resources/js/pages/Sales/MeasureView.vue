<script setup lang="ts">
import MeasureBreakdownPanel from '@/components/measure/MeasureBreakdownPanel.vue';
import type { BreakdownDimension } from '@/components/measure/MeasureBreakdownPanel.vue';
import MeasureTrendPanel from '@/components/measure/MeasureTrendPanel.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import Tile from '@/components/page/Tile.vue';
import TileGrid from '@/components/page/TileGrid.vue';
import { metricDefinitions } from '@/data/metrics';
import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import { sales } from '@/routes';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type {
    MeasureBreakdownRowData,
    MetricData,
} from '@/types/generated/Shared';

type SalesMeasureId = 'netSales' | 'grossProfit' | 'orders' | 'aov';

/**
 * A trading measure's page (hi-fi v0.1 `net-sales`, `gross-profit`, `orders`,
 * `aov`): its trend through the period, then the measure split by outlet,
 * channel, order type or category. Back goes to Sales.
 */
defineProps<{
    measure: SalesMeasureId;
    metric: MetricData;
    /** The measures its trend can be set beside, in order (Compare with). */
    compare: Partial<Record<MetricId, MetricData>>;
    breakdowns: Partial<Record<BreakdownDimension, MeasureBreakdownRowData[]>>;
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

defineOptions({
    layout: (pageProps: { measure: SalesMeasureId }) => ({
        title: __(metricDefinitions[pageProps.measure].label),
        back: sales.url(),
    }),
});
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters />

        <TileGrid>
            <Tile size="full">
                <MeasureTrendPanel
                    :id="measure"
                    :metric="metric"
                    :filters="filters"
                    :compare="compare"
                />
            </Tile>
            <Tile size="full">
                <MeasureBreakdownPanel :id="measure" :breakdowns="breakdowns" />
            </Tile>
        </TileGrid>
    </div>
</template>
