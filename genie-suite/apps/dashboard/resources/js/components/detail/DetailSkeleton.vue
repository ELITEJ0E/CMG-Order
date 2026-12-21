<script setup lang="ts">
import { Panel } from '@/components/panel';
import { __ } from '@/i18n';
import type { DetailKind } from '@/lib/detail-preview';

/**
 * A detail slide-in while its figures load: the summary's own frame (the
 * meta line, the Trend card with its four figure tabs and chart, Profile)
 * with shimmering bars where the words and figures will be, so the slide-in
 * opens on the click and fills in place.
 */
defineProps<{
    kind: DetailKind;
}>();
</script>

<template>
    <div class="detail-summary detail-skeleton" aria-hidden="true">
        <span class="skel skel--meta" />

        <Panel
            :title="kind === 'outlet' ? __('Outlet Trend') : __('Item Trend')"
            panel-class="detail-trend"
        >
            <div class="figure-tabs">
                <div v-for="n in 4" :key="n" class="figure-tab skel-tab">
                    <span class="skel skel--label" />
                    <span class="skel skel--value" />
                </div>
            </div>
            <span class="skel skel--chart" />
        </Panel>

        <Panel :title="__('Profile')" panel-class="detail-profile">
            <div class="detail-facts">
                <div v-for="n in 6" :key="n">
                    <span class="skel skel--label" />
                    <span class="skel skel--fact" />
                </div>
            </div>
        </Panel>
    </div>
</template>
