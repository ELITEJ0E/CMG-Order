<script setup lang="ts">
import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import { metricDefinition } from '@/lib/metrics';

/**
 * A measure trend's Compare with boxes (hi-fi v1.2 `.m1-compare`): one
 * checkbox a measure, ticked in its line's colour, that sets it beside the
 * trend. The v-model is the ticked measures, in the order they were ticked.
 */
const props = defineProps<{
    options: { id: MetricId; color: string }[];
    modelValue: MetricId[];
}>();

const emit = defineEmits<{
    'update:modelValue': [ids: MetricId[]];
}>();

function toggle(id: MetricId, on: boolean) {
    emit(
        'update:modelValue',
        on
            ? [...props.modelValue.filter((other) => other !== id), id]
            : props.modelValue.filter((other) => other !== id),
    );
}
</script>

<template>
    <div class="compare-with" role="group" :aria-label="__('Compare with')">
        <span class="compare-with-label" aria-hidden="true">
            {{ __('Compare with') }}
        </span>
        <label
            v-for="option in options"
            :key="option.id"
            class="compare-check"
            :class="{ 'is-on': modelValue.includes(option.id) }"
            :style="{ '--cc': option.color }"
        >
            <input
                type="checkbox"
                :checked="modelValue.includes(option.id)"
                @change="
                    toggle(
                        option.id,
                        ($event.target as HTMLInputElement).checked,
                    )
                "
            />
            <i aria-hidden="true" />
            {{ __(metricDefinition(option.id).label) }}
        </label>
    </div>
</template>
