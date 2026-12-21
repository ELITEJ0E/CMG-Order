<script setup lang="ts" generic="T">
import { usePage } from '@inertiajs/vue3';
import { computed, shallowRef, watch } from 'vue';
import type { TileSize } from '@/components/page/tile-size';
import Tile from '@/components/page/Tile.vue';
import type { DashboardFilterState } from '@/types/dashboard';

/**
 * A tile whose card reads a deferred prop (`Inertia::defer`): the skeleton
 * (`#fallback`) until its figures first arrive, then the card. A later visit
 * (a filter change, a Sync) comes back without the prop and fetches it again;
 * meanwhile the card keeps the figures it has, dimmed and marked busy, rather
 * than dropping back to the skeleton. Export waits for `data-deferred` tiles
 * that are busy.
 *
 * The slot's `filters` are the ones its figures were loaded under, so a card
 * still showing the last figures labels them as they were ("vs Jun 2026"),
 * not by the filters already chosen.
 */
const props = defineProps<{
    size: TileSize;
    /** The deferred prop: undefined while it loads. */
    value: T | undefined;
}>();

defineSlots<{
    default(props: { value: T; filters: DashboardFilterState }): unknown;
    fallback(): unknown;
}>();

const page = usePage<{ filters: DashboardFilterState }>();

/** The figures on screen, with the filters they were loaded under. */
const shown = shallowRef<{ value: T; filters: DashboardFilterState } | null>(
    props.value === undefined
        ? null
        : { value: props.value, filters: page.props.filters },
);

watch(
    () => props.value,
    (next) => {
        if (next !== undefined) {
            shown.value = { value: next, filters: page.props.filters };
        }
    },
);

const loading = computed(() => props.value === undefined);
</script>

<template>
    <Tile
        :size="size"
        :class="{ 'tile--stale': loading && shown !== null }"
        :aria-busy="loading"
        data-deferred
    >
        <slot v-if="shown" :value="shown.value" :filters="shown.filters" />
        <slot v-else name="fallback" />
    </Tile>
</template>
