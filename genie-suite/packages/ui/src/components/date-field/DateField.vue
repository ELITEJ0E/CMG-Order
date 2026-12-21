<script setup lang="ts">
import { IconCalendar } from '@tabler/icons-vue';
import { computed, ref, useTemplateRef, watch } from 'vue';
import type { HTMLAttributes } from 'vue';
import { cn } from '../../lib/utils';
import { Calendar, dmyText, isoDay, parseDmy, parseIsoDay } from '../calendar';
import { CALENDAR_TEXT } from '../calendar/types';
import { Popover, PopoverAnchor, PopoverContent, PopoverTrigger } from '../popover';
import type { DateFieldText } from './types';

/**
 * A date field (CDP prototype v1.1 `kit-fields.js` `KIT_ENHANCE`, the Form Standard's date, S13): the day written
 * DD/MM/YYYY, typed or picked from the suite's calendar, which the button at the field's end opens (as does the down
 * arrow in the field). A typed day is taken once it is whole; a day that cannot be read goes back to the field's day
 * when the field is left. The model is the day as a form sends it, `YYYY-MM-DD`, or '' when empty. The calendar keeps
 * to `min` and `max`; a typed day outside them is the form's to refuse. An attribute (an id, `data-test`,
 * `aria-invalid`) goes on the text box; `class` sizes the field.
 */
defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        min?: string | null;
        max?: string | null;
        disabled?: boolean;
        /** The app's text box classes (the CDP's `inp`). */
        inputClass?: HTMLAttributes['class'];
        class?: HTMLAttributes['class'];
        /** The field's words, each already translated by the app. */
        text?: DateFieldText;
    }>(),
    { min: null, max: null, disabled: false, inputClass: undefined, class: undefined, text: () => ({ placeholder: 'DD/MM/YYYY', choose: 'Choose a date', calendar: CALENDAR_TEXT }) },
);

const model = defineModel<string>({ default: '' });

const day = computed(() => parseIsoDay(model.value));
const minDay = computed(() => parseIsoDay(props.min));
const maxDay = computed(() => parseIsoDay(props.max));

/** What the box shows: the field's day, or what is being typed. */
const typed = ref(day.value ? dmyText(day.value) : '');

watch(day, (next) => {
    if (!next || parseDmy(typed.value)?.getTime() !== next.getTime()) {
        typed.value = next ? dmyText(next) : '';
    }
});

function onInput(): void {
    if (typed.value.trim() === '') {
        model.value = '';

        return;
    }

    const read = parseDmy(typed.value);

    if (read) {
        model.value = isoDay(read);
    }
}

/** Leaving the box: a day it can read is written out whole, anything else gives way to the field's day. */
function onBlur(): void {
    typed.value = day.value ? dmyText(day.value) : '';
}

const open = ref(false);
const input = useTemplateRef<HTMLInputElement>('input');
const calendar = useTemplateRef<InstanceType<typeof Calendar>>('calendar');

function onKey(event: KeyboardEvent): void {
    if (event.key === 'ArrowDown' && !props.disabled) {
        event.preventDefault();
        open.value = true;
    }
}

/** A day picked puts the keyboard back in the box; closed any other way, the popover leaves it where reka-ui puts it. */
let picked = false;

function pick(next: Date): void {
    model.value = isoDay(next);
    typed.value = dmyText(next);
    picked = true;
    open.value = false;
}

function onOpen(event: Event): void {
    event.preventDefault();
    calendar.value?.focusDay();
}

function onClose(event: Event): void {
    if (picked) {
        picked = false;
        event.preventDefault();
        input.value?.focus();
    }
}
</script>

<template>
    <Popover v-model:open="open">
        <PopoverAnchor as-child>
            <span :class="cn('relative inline-flex w-44 max-w-full align-middle', props.class)" data-slot="date-field">
                <input
                    ref="input"
                    v-model="typed"
                    v-bind="$attrs"
                    type="text"
                    inputmode="numeric"
                    autocomplete="off"
                    :placeholder="text.placeholder"
                    :disabled="disabled"
                    :class="cn('w-full pr-9 tabular-nums', inputClass)"
                    @input="onInput"
                    @blur="onBlur"
                    @keydown="onKey"
                />
                <PopoverTrigger
                    type="button"
                    :disabled="disabled"
                    :aria-label="text.choose"
                    class="absolute inset-y-0 right-0 inline-flex w-9 items-center justify-center rounded-r-[inherit] text-(--ink3) hover:not-disabled:text-(--ink) focus-visible:text-(--beely-blue) focus-visible:outline-none disabled:cursor-not-allowed data-[state=open]:text-(--beely-blue)"
                    data-slot="date-field-pick"
                >
                    <IconCalendar class="size-[15px]" aria-hidden="true" />
                </PopoverTrigger>
            </span>
        </PopoverAnchor>
        <PopoverContent
            align="start"
            :side-offset="6"
            :collision-padding="12"
            :aria-label="text.choose"
            class="w-auto rounded-xl border-(--line) p-3 shadow-(--el-float)"
            @open-auto-focus="onOpen"
            @close-auto-focus="onClose"
        >
            <Calendar ref="calendar" :selected="day" :min="minDay" :max="maxDay" :text="text.calendar" @pick="pick" />
        </PopoverContent>
    </Popover>
</template>
