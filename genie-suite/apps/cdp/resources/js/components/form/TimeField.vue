<script setup lang="ts">
import { IconClock } from '@tabler/icons-vue';
import { computed } from 'vue';
import Dropdown from '@/components/form/Dropdown.vue';
import { __ } from '@/i18n';
import { clockText, shortClockText } from '@/messaging';

/**
 * A time field (CDP prototype v1.1 `kit-fields.js` `KIT_ENHANCE`, S13): the clock, the time as the CDP writes it
 * ("9:00pm") and a chevron, opening the form kit's list of the day's half hours (or every `step` minutes) between `min`
 * and `max`. A time already set off the list is listed in its place. The model is `HH:MM`, or '' when not set; an optional
 * time offers its `unset` choice first. An `until` time (a Voucher's, v1.1 `voucher-builder.html` `TIMES`) ends a span
 * in the day: it lists no 12am but ends on midnight, `24:00`. `short` labels the times as v1.1's Voucher times do
 * (`hm`: "2pm", "2:30pm").
 */
const props = withDefaults(
    defineProps<{
        /** The field's name, for a screen reader: "From". */
        label: string;
        id?: string;
        /** Minutes between the times listed. */
        step?: number;
        min?: string | null;
        max?: string | null;
        invalid?: boolean;
        disabled?: boolean;
        testId?: string;
        /** An optional time: the list starts with this choice, which leaves it unset ("Any time"). */
        unset?: string;
        /** The end of a span in the day: from the first step to midnight (24:00), not from 12am. */
        until?: boolean;
        /** v1.1's Voucher times: "2pm" rather than "2:00pm". */
        short?: boolean;
    }>(),
    { id: undefined, step: 30, min: null, max: null, invalid: false, disabled: false, testId: undefined, unset: undefined, until: false, short: false },
);

const model = defineModel<string | null>({ default: '' });

const value = computed(() => (model.value ?? '').slice(0, 5));

const options = computed(() => {
    const times: string[] = [];

    for (let minutes = props.until ? props.step : 0; props.until ? minutes <= 24 * 60 : minutes < 24 * 60; minutes += props.step) {
        const time = `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;

        if ((!props.min || time >= props.min) && (!props.max || time <= props.max)) {
            times.push(time);
        }
    }

    if (/^\d{2}:\d{2}$/.test(value.value) && !times.includes(value.value)) {
        times.push(value.value);
        times.sort();
    }

    const listed = times.map((time) => ({ value: time, label: time === '24:00' ? __('midnight') : props.short ? shortClockText(time) : clockText(time) }));

    return props.unset ? [{ value: '', label: props.unset }, ...listed] : listed;
});
</script>

<template>
    <Dropdown
        :id="id"
        :model-value="value"
        :options="options"
        :aria-label="label"
        :placeholder="__('HH:MM')"
        :invalid="invalid"
        :disabled="disabled"
        :icon="IconClock"
        :test-id="testId"
        class="w-30"
        @update:model-value="(next) => (model = String(next))"
    />
</template>
