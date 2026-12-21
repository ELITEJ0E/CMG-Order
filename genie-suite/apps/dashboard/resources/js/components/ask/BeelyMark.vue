<script setup lang="ts">
import { computed, ref } from 'vue';
import beelyAttentive from '@/../images/beely-attentive.svg';
import beelyMarkWhite from '@/../images/beely-mark-white.svg';
import beelyMark from '@/../images/beely-mark.svg';
import beelyPleased from '@/../images/beely-pleased.svg';

/**
 * Beely, the assistant, as hi-fi v1.2 draws it: the prototype's own SVGs,
 * kept as they are in resources/images. `mark` (the default, `.bz-bee`,
 * `.u1-beelybtn .rest`) is the bee mark, wherever Ask Beely starts: the top
 * bar, Today's Brief and the Ask Beely panel's head. `pleased` (pose 05,
 * `.u1-beelybtn .hover`) turns to the person when they point at the top
 * bar's Ask Beely; `attentive` (pose 01, `.u1-ab-hero`) waits over the
 * panel's starter questions. `mark-white` is the mark in white, on the
 * rail's ink ground (`.u1-pb`, "powered by beely").
 *
 * It sits beside a name or label that says what it is, so it is decorative.
 * Size it with `size`, in pixels: each drawing keeps its shape inside.
 *
 * An easter egg: pointed at with a mouse more than three times in a row,
 * each time within a moment of the last, Beely spins. Not for touch, and not
 * for anyone who asked their system for reduced motion.
 */
export type BeelyPose = 'mark' | 'mark-white' | 'pleased' | 'attentive';

const props = withDefaults(defineProps<{ size?: number; pose?: BeelyPose }>(), {
    size: 20,
    pose: 'mark',
});

const SOURCES: Record<BeelyPose, string> = {
    mark: beelyMark,
    'mark-white': beelyMarkWhite,
    pleased: beelyPleased,
    attentive: beelyAttentive,
};

const src = computed(() => SOURCES[props.pose]);

/** The hover that spins Beely: the fourth in a row, "more than three". */
const HOVERS_TO_SPIN = 4;
/** How long the pointer may be away between two hovers that still count as in a row. */
const IN_A_ROW_MS = 1000;

const spinning = ref(false);
let hovers = 0;
let leftAt = 0;

function onPointerEnter(event: PointerEvent): void {
    if (event.pointerType !== 'mouse' || spinning.value) {
        return;
    }

    hovers = performance.now() - leftAt <= IN_A_ROW_MS ? hovers + 1 : 1;

    if (hovers < HOVERS_TO_SPIN) {
        return;
    }

    hovers = 0;

    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        spinning.value = true;
    }
}

function onPointerLeave(event: PointerEvent): void {
    if (event.pointerType === 'mouse') {
        leftAt = performance.now();
    }
}
</script>

<template>
    <img
        :src="src"
        alt=""
        :width="size"
        :height="size"
        class="beely-mark"
        :class="{ 'beely-spin': spinning }"
        draggable="false"
        @pointerenter="onPointerEnter"
        @pointerleave="onPointerLeave"
        @animationend="spinning = false"
    />
</template>
