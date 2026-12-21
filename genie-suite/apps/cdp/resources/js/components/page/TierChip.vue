<script setup lang="ts">
import { computed } from 'vue';

/**
 * A loyalty tier's pill (v1.1 `tierChip`), coloured by its place in the ladder, lowest first: bronze, silver, gold,
 * platinum. The place, not the name, sets the colour, so a Tenant's own tier names still read low to high; a tier
 * above the fourth keeps the fourth's.
 */
const props = defineProps<{
    code: string;
    /** The programme's tiers by code, in the ladder's order, lowest first. */
    tiers: Record<string, string>;
}>();

const step = computed(() => Math.min(Math.max(Object.keys(props.tiers).indexOf(props.code), 0), 3) + 1);
</script>

<template>
    <span class="tchip" :class="`tchip--tier-${step}`" :data-tier="code">{{ tiers[code] ?? code }}</span>
</template>
