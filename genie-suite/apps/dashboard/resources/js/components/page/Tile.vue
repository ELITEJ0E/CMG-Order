<script setup lang="ts">
import type { TileSize } from '@/components/page/tile-size';

/**
 * One card's place in a TileGrid. A fixed size is exactly its rows tall; a
 * card that holds more shows what fits, then Show All, which grows the tile
 * (`useTileFit`, FigureTable). Nothing scrolls inside it.
 */
withDefaults(
    defineProps<{
        /** See `TileSize`. */
        size?: TileSize;
    }>(),
    { size: 'full' },
);
</script>

<template>
    <div class="tile" :class="`tile--${size}`" :data-tile-size="size">
        <slot />
    </div>
</template>
