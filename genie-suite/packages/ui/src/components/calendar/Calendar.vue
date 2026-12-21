<script setup lang="ts">
import { IconChevronLeft, IconChevronRight } from '@tabler/icons-vue';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import { dateText } from '../../lib/date-text';
import { cn } from '../../lib/utils';
import { addDays, addMonths, clampDay, isoDay, monthGrid, sameDay } from './days';
import type { CalendarText } from './types';
import { CALENDAR_TEXT } from './types';

/**
 * The suite's calendar (CDP prototype v1.1 `kit-fields.js` `openCal`, `.kfx-cal`; the Dashboard's hi-fi v0.1 Filters
 * calendar, `.bz-cal`): one month, Sunday first, six weeks. The picked day is filled Beely blue, today ringed, and a
 * range's days between its ends tinted; a day outside min and max cannot be picked. The keyboard moves through the days
 * as a date grid does: arrows a day or a week, Home and End the week's ends, Page Up and Page Down a month (with Shift a
 * year), Enter or Space picks. The Dashboard's calendar adds month and year lists to its header and a button under the
 * days (Today); the CDP's names the month between its arrows. The frame around it (a popover, a filter's panel) is the
 * app's.
 */
const props = withDefaults(
    defineProps<{
        /** The day the field holds, if any. */
        selected?: Date | null;
        min?: Date | null;
        max?: Date | null;
        /** A range the day is one end of: the days between its ends are tinted. */
        range?: { start: Date; end: Date } | null;
        /** Month and year lists in the header in place of the month's name. */
        pickers?: boolean;
        /** A button under the days that picks one day: the Dashboard's Today. */
        foot?: { label: string; day: Date } | null;
        /** The calendar's words, each already translated by the app. */
        text?: CalendarText;
    }>(),
    { selected: null, min: null, max: null, range: null, pickers: false, foot: null, text: () => CALENDAR_TEXT },
);

const emit = defineEmits<{ pick: [day: Date] }>();

const today = new Date();
today.setHours(0, 0, 0, 0);

const clamp = (day: Date): Date => clampDay(day, props.min, props.max);

/** The day the keyboard is on: the only day in the tab order. */
const focused = ref<Date>(clamp(props.selected ?? today));
const year = ref(focused.value.getFullYear());
const month = ref(focused.value.getMonth());

watch(
    () => props.selected,
    (day) => {
        if (day) {
            show(clamp(day));
        }
    },
);

function show(day: Date): void {
    focused.value = day;
    year.value = day.getFullYear();
    month.value = day.getMonth();
}

const cells = computed(() => monthGrid(year.value, month.value));
const weeks = computed(() => Array.from({ length: 6 }, (_, week) => cells.value.slice(week * 7, week * 7 + 7)));
const title = computed(() => `${props.text.months[month.value]} ${year.value}`);

const monthKey = (y: number, m: number): number => y * 12 + m;
const key = computed(() => monthKey(year.value, month.value));
const minKey = computed(() => (props.min ? monthKey(props.min.getFullYear(), props.min.getMonth()) : -Infinity));
const maxKey = computed(() => (props.max ? monthKey(props.max.getFullYear(), props.max.getMonth()) : Infinity));

const years = computed(() => {
    const from = props.min?.getFullYear() ?? year.value - 10;
    const to = props.max?.getFullYear() ?? year.value + 10;

    return Array.from({ length: to - from + 1 }, (_, index) => from + index);
});

function off(day: Date): boolean {
    return (props.min !== null && isoDay(day) < isoDay(props.min)) || (props.max !== null && isoDay(day) > isoDay(props.max));
}

function inRange(day: Date): boolean {
    return props.range !== null && isoDay(day) > isoDay(props.range.start) && isoDay(day) < isoDay(props.range.end);
}

/** The arrows beside the month: the same day a month on, kept inside min and max. */
function go(direction: -1 | 1): void {
    show(clamp(addMonths(focused.value, direction)));
}

function setMonth(value: number): void {
    show(clamp(new Date(year.value, value, Math.min(focused.value.getDate(), new Date(year.value, value + 1, 0).getDate()))));
}

function setYear(value: number): void {
    show(clamp(new Date(value, month.value, Math.min(focused.value.getDate(), new Date(value, month.value + 1, 0).getDate()))));
}

const grid = useTemplateRef<HTMLElement>('grid');

/** Puts the keyboard on the focused day (on opening the calendar, and after each move). */
function focusDay(): void {
    void nextTick(() => grid.value?.querySelector<HTMLButtonElement>(`[data-day="${isoDay(focused.value)}"]`)?.focus({ preventScroll: true }));
}

function onKey(event: KeyboardEvent): void {
    const day = focused.value;
    const moves: Record<string, () => Date> = {
        ArrowLeft: () => addDays(day, -1),
        ArrowRight: () => addDays(day, 1),
        ArrowUp: () => addDays(day, -7),
        ArrowDown: () => addDays(day, 7),
        Home: () => addDays(day, -day.getDay()),
        End: () => addDays(day, 6 - day.getDay()),
        PageUp: () => addMonths(day, event.shiftKey ? -12 : -1),
        PageDown: () => addMonths(day, event.shiftKey ? 12 : 1),
    };
    const move = moves[event.key];

    if (!move) {
        return;
    }

    event.preventDefault();
    show(clamp(move()));
    focusDay();
}

defineExpose({ focusDay });

const navClass =
    'inline-flex size-7 flex-none items-center justify-center rounded-md text-(--ink3) hover:not-disabled:bg-accent hover:not-disabled:text-(--ink) disabled:cursor-not-allowed disabled:opacity-25 focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-(--beely-blue) [&_svg]:size-4';
/** Seven days a row, each `--cal-day` square (32px; the Dashboard's Compare popover sets 28px). */
const row = 'grid grid-cols-[repeat(7,minmax(var(--cal-day,32px),1fr))] justify-items-center gap-0.5';
const pickerClass =
    'h-8 cursor-pointer rounded-md border border-(--line) bg-(--card-bg) px-2 text-[13px] font-medium text-(--ink) hover:border-(--ink4) focus:border-(--beely-blue) focus:outline-none';

function dayClass(day: Date): string {
    const picked = props.selected !== null && sameDay(day, props.selected);

    return cn(
        'block size-[var(--cal-day,32px)] rounded-md text-[13px] font-medium tabular-nums text-(--ink) hover:not-disabled:bg-accent focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-(--beely-blue) disabled:cursor-not-allowed disabled:opacity-45',
        day.getMonth() !== month.value && 'text-(--ink3)',
        sameDay(day, today) && !picked && 'shadow-[inset_0_0_0_1px_var(--line2)]',
        inRange(day) && 'rounded-none bg-[color-mix(in_srgb,var(--beely-blue)_7%,transparent)] text-(--beely-blue)',
        picked && 'bg-(--beely-blue) font-semibold text-white hover:not-disabled:bg-(--beely-blue)',
    );
}
</script>

<template>
    <div class="min-w-max" data-slot="calendar">
        <div class="mb-2.5 flex items-center justify-between gap-1.5">
            <button type="button" :class="navClass" :aria-label="text.previousMonth" :disabled="key <= minKey" @click="go(-1)">
                <IconChevronLeft aria-hidden="true" />
            </button>
            <span v-if="pickers" class="flex gap-1.5">
                <select
                    :value="month"
                    :aria-label="text.month"
                    :class="pickerClass"
                    data-native
                    @change="setMonth(Number(($event.target as HTMLSelectElement).value))"
                >
                    <option v-for="(label, index) in text.months" :key="label" :value="index" :disabled="monthKey(year, index) < minKey || monthKey(year, index) > maxKey">
                        {{ label }}
                    </option>
                </select>
                <select :value="year" :aria-label="text.year" :class="pickerClass" data-native @change="setYear(Number(($event.target as HTMLSelectElement).value))">
                    <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
                </select>
            </span>
            <span v-else class="text-[13.5px] font-bold text-(--ink)" aria-live="polite">{{ title }}</span>
            <button type="button" :class="navClass" :aria-label="text.nextMonth" :disabled="key >= maxKey" @click="go(1)">
                <IconChevronRight aria-hidden="true" />
            </button>
        </div>
        <div ref="grid" role="grid" :aria-label="title" @keydown="onKey">
            <div role="row" :class="cn(row, 'mb-1.5')">
                <span v-for="(label, index) in text.days" :key="index" role="columnheader" class="text-center text-xs leading-[18px] font-medium text-(--ink3)">{{ label }}</span>
            </div>
            <div v-for="(week, index) in weeks" :key="index" role="row" :class="cn(row, '[&+&]:mt-0.5')">
                <div v-for="day in week" :key="day.getTime()" role="gridcell" :aria-selected="selected !== null && sameDay(day, selected) ? 'true' : undefined">
                    <button
                        type="button"
                        :class="dayClass(day)"
                        :data-day="isoDay(day)"
                        :tabindex="sameDay(day, focused) ? 0 : -1"
                        :disabled="off(day)"
                        :aria-label="dateText(day)"
                        @click="emit('pick', day)"
                        @focus="focused = day"
                    >
                        {{ day.getDate() }}
                    </button>
                </div>
            </div>
        </div>
        <div v-if="foot" class="mt-2.5 flex justify-end border-t border-(--line2) pt-2">
            <button type="button" class="text-xs font-semibold text-(--beely-blue) hover:underline hover:underline-offset-2" @click="emit('pick', foot.day)">
                {{ foot.label }}
            </button>
        </div>
    </div>
</template>
