<script setup lang="ts">
/**
 * A number with its unit (the Pattern Kit's `.affix`): RM before it, days or % after it, in one box.
 */
defineProps<{
    prefix?: string;
    suffix?: string;
    invalid?: boolean;
    disabled?: boolean;
}>();

const value = defineModel<string>({ required: true });

defineOptions({ inheritAttrs: false });
</script>

<template>
    <span class="affix" :class="{ 'is-bad': invalid, 'is-off': disabled }">
        <span v-if="prefix" aria-hidden="true">{{ prefix }}</span>
        <input v-model="value" v-bind="$attrs" type="number" inputmode="decimal" :disabled="disabled" :aria-invalid="invalid || undefined" />
        <span v-if="suffix" class="suf" aria-hidden="true">{{ suffix }}</span>
    </span>
</template>
