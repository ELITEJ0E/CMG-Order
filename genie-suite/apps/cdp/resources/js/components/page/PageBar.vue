<script setup lang="ts">
/**
 * The bar at the top of a page, under the top bar (CDP hi-fi v1.0 `.pbar`): what the page
 * holds on the left, the page's actions on the right. The page's title is in the top bar.
 */
defineProps<{
    /** What the page holds, e.g. "Every member who has joined, as at today". Already translated. */
    scope?: string;
}>();

defineSlots<{
    /** A control before the scope that says what the page looks at, such as All Banners and Pop-ups' platform. */
    lead?: () => unknown;
    /** The page's buttons (`page-btn`, `page-btn--sec`). */
    default?: () => unknown;
}>();
</script>

<template>
    <div class="page-bar" data-test="page-bar">
        <slot name="lead" />
        <span v-if="scope" class="page-bar-scope">{{ scope }}</span>
        <div v-if="$slots.default" class="page-bar-acts">
            <slot />
        </div>
    </div>
</template>
