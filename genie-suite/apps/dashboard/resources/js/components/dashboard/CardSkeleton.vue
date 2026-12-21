<script setup lang="ts">
import { Panel } from '@/components/panel';
import { __ } from '@/i18n';

/**
 * A My Dashboard card while its figures load (`DeferredTile`'s fallback):
 * the card's own frame and title, with shimmering bars (`.skel`) where its
 * figures will be.
 */
defineProps<{
    kind: 'live' | 'kpi' | 'panel';
    /** The panel's title, as the loaded card shows it. */
    title?: string;
}>();
</script>

<template>
    <section v-if="kind === 'live'" class="live" aria-hidden="true">
        <header class="live-head">
            <span class="live-title">
                <h3>{{ __('Live Updates') }}</h3>
            </span>
        </header>
        <div class="live-tiles">
            <div v-for="n in 2" :key="n" class="live-tile">
                <span class="skel skel--label" />
                <span class="skel skel--value" />
            </div>
        </div>
    </section>

    <div v-else-if="kind === 'kpi'" class="kpi-card" aria-hidden="true">
        <span class="skel skel--label" />
        <span class="skel skel--kpi" />
        <span class="skel skel--pill" />
        <span class="skel skel--spark" />
    </div>

    <Panel v-else :title="title ?? ''" aria-hidden="true">
        <div class="skel-rows">
            <span v-for="n in 6" :key="n" class="skel skel--row" />
        </div>
    </Panel>
</template>
