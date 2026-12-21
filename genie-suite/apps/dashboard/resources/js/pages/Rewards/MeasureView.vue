<script setup lang="ts">
import MeasureTrendPanel from '@/components/measure/MeasureTrendPanel.vue';
import MonthlyTrendPanel from '@/components/measure/MonthlyTrendPanel.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import Tile from '@/components/page/Tile.vue';
import TileGrid from '@/components/page/TileGrid.vue';
import RewardBreakdownPanel from '@/components/rewards/RewardBreakdownPanel.vue';
import type {
    RewardBreakdowns,
    RewardMeasureId,
} from '@/components/rewards/RewardBreakdownPanel.vue';
import { metricDefinitions } from '@/data/metrics';
import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import { rewards } from '@/routes';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type { MonthPointData } from '@/types/generated/Rewards';
import type { MetricData } from '@/types/generated/Shared';

/**
 * A Rewards measure's page (hi-fi v0.1 `member-sales-share`,
 * `member-vs-non-member-order-value`, `reward-cost`, `points-outstanding`):
 * its trend, through the period or month by month over the 12 months to the
 * period's, then its breakdown by outlet or by tier. Back goes to Rewards.
 */
defineProps<{
    measure: RewardMeasureId;
    metric: MetricData;
    /** The measures its trend can be set beside, in order (Compare with). */
    compare: Partial<Record<MetricId, MetricData>>;
    months: MonthPointData[];
    breakdowns: RewardBreakdowns;
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

defineOptions({
    layout: (pageProps: { measure: RewardMeasureId }) => ({
        title: __(metricDefinitions[pageProps.measure].label),
        back: rewards.url(),
    }),
});
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters :controls="['period', 'outlets']" />

        <TileGrid>
            <Tile size="full">
                <MonthlyTrendPanel
                    v-if="measure === 'memberAovUplift'"
                    :id="measure"
                    :metric="metric"
                    :months="months"
                />
                <MonthlyTrendPanel
                    v-else-if="measure === 'pointsOutstanding'"
                    :id="measure"
                    :metric="metric"
                    :months="months"
                    :title="__('Liability Against Member Sales')"
                />
                <MeasureTrendPanel
                    v-else
                    :id="measure"
                    :metric="metric"
                    :filters="filters"
                    :compare="compare"
                />
            </Tile>
            <Tile size="full">
                <RewardBreakdownPanel
                    :measure="measure"
                    :breakdowns="breakdowns"
                />
            </Tile>
        </TileGrid>
    </div>
</template>
