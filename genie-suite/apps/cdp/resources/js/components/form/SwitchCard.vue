<script setup lang="ts">
/**
 * A setting that is on or off (the Pattern Kit's `.switch-card` with its `.vswitch`): what it does and what off means
 * on the left, the switch on the right; the whole card toggles it. A checkbox with `role="switch"` underneath.
 */
defineProps<{
    title: string;
    description?: string;
    testId?: string;
}>();

const on = defineModel<boolean>({ required: true });
</script>

<template>
    <label class="switch-card">
        <span class="switch-card-t">
            <b>{{ title }}</b>
            <span v-if="description">{{ description }}</span>
        </span>
        <span class="vswitch">
            <input v-model="on" type="checkbox" role="switch" :data-test="testId" />
            <i aria-hidden="true" />
        </span>
    </label>
</template>
