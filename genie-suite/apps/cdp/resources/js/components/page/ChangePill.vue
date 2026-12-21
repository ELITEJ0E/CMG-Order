<script setup lang="ts">
import { computed } from 'vue';
import type { Change } from '@/change';

/**
 * A change outside a KPI card (the design system's change pill; the Dashboard's DeltaCell): the printed change in the
 * status ink on its fill, with a triangle unless it is flat.
 */
const props = defineProps<{
    change: Change;
}>();

const triangle = computed(() => (props.change.status !== 'flat' && props.change.direction !== 'steady' ? props.change.direction : null));
</script>

<template>
    <span class="change-pill" :class="`change-pill--${change.status}`">
        <i v-if="triangle" class="change-pill-tri" :class="`change-pill-tri--${triangle}`" aria-hidden="true" />
        {{ change.text }}
    </span>
</template>
