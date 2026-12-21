<script setup lang="ts">
/** A card in a record's rail (`campaign-page.js` `railBox`): its name, an optional chip beside it, a line under it, then its body. */
defineProps<{ title: string; sub?: string }>();

defineSlots<{ chip?: () => unknown; default?: () => unknown }>();
</script>

<template>
    <section class="rail-box">
        <h3>
            <span>{{ title }}</span>
            <slot name="chip" />
        </h3>
        <p v-if="sub" class="rail-sub">{{ sub }}</p>
        <slot />
    </section>
</template>
