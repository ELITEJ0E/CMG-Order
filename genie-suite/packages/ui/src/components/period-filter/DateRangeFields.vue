<script setup lang="ts">
import { IconCalendar } from '@tabler/icons-vue';
import { useId } from 'vue';
import { dateText } from '../../lib/date-text';
import type { DateRange } from '../../lib/period';
import { pickDay } from '../../lib/period';
import { Calendar } from '../calendar';
import type { PeriodFilterText } from './types';

/**
 * From and To (hi-fi v0.1 spec, Filters; .bz-pp-dates): each field opens a calendar under it, and a pick closes it.
 * `editing` is the field whose calendar is open, so the popover can close that first on Escape. The calendar is the
 * suite's, with the month and year lists and Today (the last day with figures) of the hi-fi's `.bz-cal`, and the rest
 * of the range tinted.
 */
defineProps<{
    min: Date;
    max: Date;
    /** The fields' and the calendar's words, each already translated by the app. */
    text: Pick<PeriodFilterText, 'from' | 'to' | 'today' | 'calendar'>;
}>();

const range = defineModel<DateRange>({ required: true });
const editing = defineModel<'from' | 'to' | null>('editing', {
    default: null,
});

const emit = defineEmits<{
    /** A day was picked, so the range is now custom. */
    picked: [];
}>();

const uid = useId();

const fields = ['from', 'to'] as const;

function dateOf(field: 'from' | 'to'): Date {
    return field === 'from' ? range.value.start : range.value.end;
}

function toggle(field: 'from' | 'to') {
    editing.value = editing.value === field ? null : field;
}

function pick(day: Date) {
    if (!editing.value) {
        return;
    }

    range.value = pickDay(range.value, editing.value, day);
    editing.value = null;
    emit('picked');
}
</script>

<template>
    <div class="filter-dates">
        <div v-for="field in fields" :key="field" class="filter-date">
            <span :id="`${uid}-${field}`" class="filter-date-label">
                {{ text[field] }}
            </span>
            <button
                type="button"
                class="filter-date-input"
                :class="{ 'is-act': editing === field }"
                :aria-expanded="editing === field"
                :aria-labelledby="`${uid}-${field} ${uid}-${field}-value`"
                @click="toggle(field)"
            >
                <span :id="`${uid}-${field}-value`">{{ dateText(dateOf(field)) }}</span>
                <IconCalendar aria-hidden="true" />
            </button>
        </div>
        <div v-if="editing" class="filter-cal" :class="{ 'filter-cal--to': editing === 'to' }">
            <Calendar
                :key="editing"
                :selected="dateOf(editing)"
                :range="range"
                :min="min"
                :max="max"
                pickers
                :foot="{ label: text.today, day: max }"
                :text="text.calendar"
                @pick="pick"
            />
        </div>
    </div>
</template>
