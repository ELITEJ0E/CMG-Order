<script setup lang="ts">
import MixSegmentsPanel from '@/components/mix/MixSegmentsPanel.vue';
import MixSharePanel from '@/components/mix/MixSharePanel.vue';
import MixSpreadPanel from '@/components/mix/MixSpreadPanel.vue';
import PageFilters from '@/components/page/PageFilters.vue';
import Tile from '@/components/page/Tile.vue';
import TileGrid from '@/components/page/TileGrid.vue';
import { __ } from '@/i18n';
import { MIX_PAGES } from '@/lib/mix';
import type { MixLens } from '@/lib/mix';
import { sales } from '@/routes';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type {
    MixSegmentRowData,
    MixSpreadRowData,
} from '@/types/generated/Sales';

/**
 * A mix's page (hi-fi v0.1 `channels`, `order-types`, `dayparts`,
 * `payment-methods`): the segments' figures, each one's share through the
 * period, then the split by outlet or region. Back goes to Sales.
 */
defineProps<{
    lens: MixLens;
    segments: MixSegmentRowData[];
    byOutlet: MixSpreadRowData[];
    byRegion: MixSpreadRowData[];
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
}>();

defineOptions({
    layout: (pageProps: { lens: MixLens }) => ({
        title: __(MIX_PAGES[pageProps.lens].title),
        back: sales.url(),
    }),
});
</script>

<template>
    <div data-dashboard class="flex min-w-0 flex-col gap-3">
        <PageFilters />

        <TileGrid>
            <Tile size="full">
                <MixSegmentsPanel :lens="lens" :segments="segments" />
            </Tile>
            <Tile v-if="segments.length > 0" size="full">
                <MixSharePanel :lens="lens" :segments="segments" />
            </Tile>
            <Tile size="full">
                <MixSpreadPanel
                    :lens="lens"
                    :segments="segments"
                    :by-outlet="byOutlet"
                    :by-region="byRegion"
                />
            </Tile>
        </TileGrid>
    </div>
</template>
