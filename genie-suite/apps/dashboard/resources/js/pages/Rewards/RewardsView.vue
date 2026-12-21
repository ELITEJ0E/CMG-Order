<script setup lang="ts">
import MetricCard from '@/components/page/MetricCard.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import Tile from '@/components/page/Tile.vue';
import TileGrid from '@/components/page/TileGrid.vue';
import MembersByTierPanel from '@/components/rewards/MembersByTierPanel.vue';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { rewardNote } from '@/lib/kpi-notes';
import { measurePath } from '@/lib/measure-page';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type { RewardNotesData, TierRowData } from '@/types/generated/Rewards';
import type { MetricData } from '@/types/generated/Shared';

type RewardMetric =
    | 'memberSalesShare'
    | 'memberAovUplift'
    | 'rewardCost'
    | 'pointsOutstanding';

/**
 * Loyalty ▸ Rewards (hi-fi v0.1 `#rewards`): are members worth what their
 * rewards cost? The four figures, each opening its measure page, then
 * Members by Tier.
 */
defineProps<{
    metrics: Record<RewardMetric, MetricData>;
    notes: RewardNotesData;
    tiers: TierRowData[];
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

const KPIS: RewardMetric[] = [
    'memberSalesShare',
    'memberAovUplift',
    'rewardCost',
    'pointsOutstanding',
];

const { href } = useDashboardFilters();

function cardHref(id: RewardMetric): string | undefined {
    const path = measurePath(id);

    return path === undefined ? undefined : href(path);
}
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters :controls="['period', 'outlets']" />

        <TileGrid>
            <Tile v-for="id in KPIS" :key="id" size="kpi">
                <MetricCard
                    :id="id"
                    :metric="metrics[id]"
                    :filters="filters"
                    :note="rewardNote(id, metrics[id], notes)"
                    :href="cardHref(id)"
                />
            </Tile>
            <Tile size="full">
                <MembersByTierPanel :tiers="tiers" />
            </Tile>
        </TileGrid>
    </div>
</template>
