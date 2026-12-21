<script setup lang="ts">
import { DateField } from '@genie/ui/components/date-field';
import type { DateFieldText } from '@genie/ui/components/date-field';
import { computed } from 'vue';
import { __ } from '@/i18n';

/**
 * The CDP's date field (CDP prototype v1.1 `kit-fields.js` `KIT_ENHANCE`, S13): `@genie/ui`'s, typed or picked as
 * DD/MM/YYYY, in the form kit's text box and the CDP's words. Small (176px) unless a class sizes it. The model is
 * `YYYY-MM-DD`, or '' when empty; an attribute (an id, `data-test`, `aria-invalid`) goes on its text box.
 */
defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        min?: string | null;
        max?: string | null;
        disabled?: boolean;
        class?: string;
        /** The field's label, already translated: names the calendar's button ("Choose a date for Valid from"), so two fields on a form are told apart. */
        label?: string;
    }>(),
    {
        min: null,
        max: null,
        disabled: false,
        class: undefined,
        label: undefined,
    },
);

const model = defineModel<string | null>({ default: '' });

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const DAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];

const text = computed<DateFieldText>(() => ({
    placeholder: __('DD/MM/YYYY'),
    choose: props.label ? __('Choose a date for :label', { label: props.label }) : __('Choose a date'),
    calendar: {
        previousMonth: __('Previous month'),
        nextMonth: __('Next month'),
        month: __('Month'),
        year: __('Year'),
        months: MONTHS.map((month) => __(month)),
        days: DAYS.map((day) => __(day)),
    },
}));
</script>

<template>
    <DateField
        :model-value="model ?? ''"
        v-bind="$attrs"
        :class="props.class"
        :min="min"
        :max="max"
        :disabled="disabled"
        input-class="inp"
        :text="text"
        @update:model-value="(value: string) => (model = value)"
    />
</template>
