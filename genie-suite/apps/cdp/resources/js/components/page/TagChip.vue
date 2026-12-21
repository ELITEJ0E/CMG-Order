<script setup lang="ts">
/**
 * A quiet categorical tag (v1.1 `tagChip`, our `.tchip`): no dot, no icon, never a state. A tone colours it: `pos` a
 * yes that matters (Can Be Messaged), `brand` a Member against a Guest. A tier has its own, TierChip.
 */
defineProps<{
    tone?: 'pos' | 'brand';
}>();
</script>

<template>
    <span class="tchip" :class="tone && `tchip--${tone}`"><slot /></span>
</template>
