<script setup lang="ts">
import MeasureBreakdownPanel from '@/components/measure/MeasureBreakdownPanel.vue';
import type { BreakdownDimension } from '@/components/measure/MeasureBreakdownPanel.vue';
import MeasureTrendPanel from '@/components/measure/MeasureTrendPanel.vue';
import RecencyDistributionPanel from '@/components/members/RecencyDistributionPanel.vue';
import RetentionBreakdownPanel from '@/components/members/RetentionBreakdownPanel.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import Tile from '@/components/page/Tile.vue';
import TileGrid from '@/components/page/TileGrid.vue';
import { metricDefinitions } from '@/data/metrics';
import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import { members } from '@/routes';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type {
    RecencyBandData,
    RetentionRowData,
} from '@/types/generated/Members';
import type {
    MeasureBreakdownRowData,
    MetricData,
} from '@/types/generated/Shared';

type MemberMeasureId =
    | 'activeMembers'
    | 'newMembers'
    | 'memberRetentionRate'
    | 'membersAtRisk';

/**
 * A Members measure's page (hi-fi v0.1 `active-members`, `new-members`,
 * `member-retention-rate`, `members-at-risk`): its trend through the period,
 * then the figure by outlet or by the channel members joined through.
 * Member Retention Rate's rows show the members behind the rate; Members at
 * Risk is the Recency Distribution alone, as drawn. Back goes to Members.
 */
defineProps<{
    measure: MemberMeasureId;
    metric: MetricData | null;
    /** The measures its trend can be set beside, in order (Compare with). */
    compare: Partial<Record<MetricId, MetricData>>;
    breakdowns: Partial<Record<BreakdownDimension, MeasureBreakdownRowData[]>>;
    retention: Partial<
        Record<'outlets' | 'joined-through', RetentionRowData[]>
    >;
    recency: RecencyBandData[];
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

defineOptions({
    layout: (pageProps: { measure: MemberMeasureId }) => ({
        title: __(metricDefinitions[pageProps.measure].label),
        back: members.url(),
    }),
});
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters :controls="['period', 'outlets']" />

        <TileGrid>
            <Tile v-if="metric" size="full">
                <MeasureTrendPanel
                    :id="measure"
                    :metric="metric"
                    :filters="filters"
                    :compare="compare"
                />
            </Tile>
            <Tile v-if="measure === 'membersAtRisk'" size="full">
                <RecencyDistributionPanel :bands="recency" />
            </Tile>
            <Tile v-else-if="measure === 'memberRetentionRate'" size="full">
                <RetentionBreakdownPanel :breakdowns="retention" />
            </Tile>
            <Tile v-else size="full">
                <MeasureBreakdownPanel
                    :id="measure"
                    :breakdowns="breakdowns"
                    periods
                />
            </Tile>
        </TileGrid>
    </div>
</template>
