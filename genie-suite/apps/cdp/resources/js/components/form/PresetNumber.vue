<script setup lang="ts">
import { computed, ref } from 'vue';
import { __ } from '@/i18n';

/**
 * A count with a few presets (the Pattern Kit's `renderPresetNumber`): a segmented row of the presets, Unlimited and
 * Custom, which wraps where it outgrows the room, and under Custom a short number box with its words before and its
 * unit after. The model is the count as typed, '' for Unlimited. Without Unlimited, it is a number with presets, as a
 * points multiplier (×2, ×3, … or Custom from ×1.5 in halves). A preset need not be a number (an Automation's timing
 * keys); Custom then starts from its own number.
 */
const props = withDefaults(
    defineProps<{
        presets?: string[];
        /** Custom's number when it is first picked. */
        customDefault?: string;
        /** The unit after the number box: "redemptions". */
        unit: string;
        /** What the row chooses, for a screen reader. */
        label: string;
        invalid?: boolean;
        testId?: string;
        /** Whether Unlimited is a choice. */
        unlimited?: boolean;
        /** The number box's least and greatest value, and its step. */
        min?: string;
        max?: string;
        step?: string;
        /** Words before the number box: "When within". */
        prefix?: string;
        /** A preset's label, "2x" for 2. */
        presetLabel?: (preset: string) => string;
    }>(),
    {
        presets: () => ['1', '2', '5'],
        customDefault: '3',
        invalid: false,
        testId: 'preset',
        unlimited: true,
        min: '1',
        max: undefined,
        step: '1',
        prefix: undefined,
        presetLabel: (preset: string) => preset,
    },
);

const model = defineModel<string>({ required: true });

/** Custom stays picked while its number matches a preset, once chosen. */
const customPicked = ref(model.value !== '' && !props.presets.includes(model.value));

const choice = computed(() => (customPicked.value ? 'custom' : model.value === '' ? 'unlimited' : model.value));

const options = computed(() => [
    ...props.presets.map((preset) => ({ value: preset, label: props.presetLabel(preset) })),
    ...(props.unlimited ? [{ value: 'unlimited', label: __('Unlimited') }] : []),
    { value: 'custom', label: __('Custom') },
]);

const NUMBER = /^\d+(\.\d+)?$/;

function pick(value: string): void {
    customPicked.value = value === 'custom';

    if (value === 'custom') {
        model.value = NUMBER.test(model.value) ? model.value : props.customDefault;
    } else {
        model.value = value === 'unlimited' ? '' : value;
    }
}
</script>

<template>
    <div class="preset-num">
        <div class="seg-switch" role="group" :aria-label="label">
            <button
                v-for="option in options"
                :key="option.value"
                type="button"
                :aria-pressed="choice === option.value"
                :data-test="`${testId}-${option.value}`"
                @click="pick(option.value)"
            >
                {{ option.label }}
            </button>
        </div>
        <span v-if="customPicked" class="preset-custom">
            <span v-if="prefix" aria-hidden="true">{{ prefix }}</span>
            <input
                v-model="model"
                type="number"
                inputmode="decimal"
                class="inp num"
                :min="min"
                :max="max"
                :step="step"
                :aria-invalid="invalid || undefined"
                :aria-label="label"
                :data-test="`${testId}-number`"
            />
            <span v-if="unit" aria-hidden="true">{{ unit }}</span>
        </span>
    </div>
</template>
