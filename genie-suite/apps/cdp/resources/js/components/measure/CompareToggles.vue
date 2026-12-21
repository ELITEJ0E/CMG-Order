<script setup lang="ts" generic="K extends string">
import { __ } from '@/i18n';

/**
 * A measure trend's Compare with boxes (the design system's: the Dashboard's `components/measure/CompareToggles.vue`;
 * hi-fi v1.2 `.m1-compare`, CDP prototype v1.1 `shell.js` `.tp-ck`): one checkbox a figure, ticked in its line's
 * colour, that sets it beside the trend. Every figure can be ticked at once, whatever its unit (v1.1's `capTicks`
 * emptied). The v-model is the ticked figures, in the order they were ticked.
 */
defineProps<{
    options: { key: K; label: string; color: string }[];
}>();

const model = defineModel<K[]>({ required: true });

function toggle(key: K, on: boolean): void {
    model.value = on ? [...model.value.filter((other) => other !== key), key] : model.value.filter((other) => other !== key);
}
</script>

<template>
    <div class="compare-with" role="group" :aria-label="__('Compare with')">
        <span class="compare-with-label" aria-hidden="true">{{ __('Compare with') }}</span>
        <label
            v-for="option in options"
            :key="option.key"
            class="compare-check"
            :class="{ 'is-on': model.includes(option.key) }"
            :style="{ '--cc': option.color }"
            :data-test="`compare-with-${option.key}`"
        >
            <input
                type="checkbox"
                :checked="model.includes(option.key)"
                @change="toggle(option.key, ($event.target as HTMLInputElement).checked)"
            />
            <i aria-hidden="true" />
            {{ option.label }}
        </label>
        <slot />
    </div>
</template>
