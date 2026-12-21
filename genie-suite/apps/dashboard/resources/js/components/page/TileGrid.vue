<script setup lang="ts">
import { onUpdated, ref } from 'vue';
import { useKpiHeadSync } from '@/composables/useKpiHeadSync';

/**
 * The one card grid (hi-fi v0.1, the prototype's `.bz-dgrid`): four columns,
 * `--gap-card` between cards, and a row as high as a KPI card (`--dg-row`).
 * Every card is a direct `Tile` with a named size, placed in order, so a page
 * (and a Customise layout) is an ordered list of cards and their sizes.
 *
 * It reflows by its own width, so it answers to a panel narrowing the page,
 * as the prototype's CSS draws it (HITL 5): at 940px and under a chart or
 * table takes the full width while KPI cards stay four across; at 640px and
 * under two KPI cards share a row. Never one column.
 *
 * Every KPI card's head in the grid gets the height of the tallest, so a
 * label that wraps keeps the figures level.
 */
const grid = ref<HTMLElement | null>(null);
const { syncKpiHeads } = useKpiHeadSync(grid);

// A new period can change which labels wrap without resizing the grid.
onUpdated(syncKpiHeads);
</script>

<template>
    <div ref="grid" class="tile-grid">
        <slot />
    </div>
</template>
