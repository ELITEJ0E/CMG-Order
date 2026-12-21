<script setup lang="ts">
import SinceOpeningChart from '@/components/growth/SinceOpeningChart.vue';
import { Panel, PanelEmpty } from '@/components/panel';
import { __ } from '@/i18n';
import type { NewOutletRowData } from '@/types/generated/Outlets';

/**
 * Sales Since Opening (hi-fi v0.1 `new-outlet-performance`): the outlets
 * opened in the last 12 months, week by week since opening against the
 * median mature outlet.
 */
defineProps<{
    outlets: NewOutletRowData[];
    matureCount: number;
    maturePerWeek: number | null;
}>();
</script>

<template>
    <Panel :title="__('Sales Since Opening')">
        <PanelEmpty
            v-if="outlets.length === 0"
            variant="inline"
            :message="
                __(
                    'No outlet opened in the 12 months to the end of the period.',
                )
            "
        />
        <SinceOpeningChart
            v-else
            :outlets="outlets"
            :mature-per-week="maturePerWeek"
            :mature-count="matureCount"
        />
    </Panel>
</template>
