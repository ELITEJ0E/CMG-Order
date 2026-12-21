<script setup lang="ts">
import SwitchCard from './SwitchCard.vue';

/**
 * A setting that is on or off with the fields it opens (the Pattern Kit's `.toggle-box`): a switch card as its head,
 * and, while it is on, its fields below on the card's second ground.
 */
defineProps<{
    title: string;
    description?: string;
    testId?: string;
}>();

const on = defineModel<boolean>({ required: true });
</script>

<template>
    <div class="toggle-box">
        <SwitchCard v-model="on" :title="title" :description="description" :test-id="testId" />
        <div v-if="on && $slots.default" class="toggle-box-b">
            <slot />
        </div>
    </div>
</template>
