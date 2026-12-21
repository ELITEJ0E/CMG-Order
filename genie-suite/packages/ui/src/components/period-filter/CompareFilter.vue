<script setup lang="ts">
import { IconArrowsRightLeft, IconCheck } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import type { CompareAlign, CompareMode, DateRange } from '../../lib/period';
import {
    compareHover,
    compareModes,
    comparePillText,
    compareRangeFor,
    defaultAlign,
    isBeforeDay,
    matchMoves,
    matchText,
    normalizeRange,
    shownMode,
} from '../../lib/period';
import { Popover, PopoverContent } from '../popover';
import DateRangeFields from './DateRangeFields.vue';
import FilterPill from './FilterPill.vue';
import { usePeriodScope } from './scope';

/**
 * The Compare pill (Period and Comparison Guidelines §6): Previous Period, Previous Year or Custom Range, the same
 * names for every period (D5). Previous Period is not offered where it equals Previous Year (D8): Year to Date, Last
 * 12 Months, a whole year; there it shows as Previous Year. Match By (Day of Week, Exact Date) shows only where it
 * changes the dates, each choice with its dates in brackets (D6), and the pill then names it in brackets. Previous
 * Period and Previous Year apply on a click; a custom range waits for Apply. Away from Previous Period the pill is on;
 * its × returns to Previous Period under the period's own match. It reads and changes the comparison an ancestor
 * provides (`providePeriodScope`).
 */
const props = withDefaults(
    defineProps<{
        /** The compared dates as the pill's tooltip (the Dashboard); the CDP's prototype has none. */
        hover?: boolean;
    }>(),
    { hover: true },
);

const { today, earliest, compareTime, period, compare, mode, align, rolling: rollingRef, applyCompare, text } = usePeriodScope();

/** The last N days rolling with today, as the app's URL holds them: never to date or a year. */
const rolling = computed(() => rollingRef?.value ?? false);

const ALIGNS: CompareAlign[] = ['weekday', 'date'];

const open = ref(false);
const editing = ref<'from' | 'to' | null>(null);
const chosen = ref<CompareMode>('previous');
const draft = ref<DateRange | null>(null);

watch(open, (isOpen) => {
    if (isOpen && compare.value) {
        chosen.value = mode.value;
        draft.value = compare.value;
        editing.value = null;
    }
});

const modes = computed(() => (period.value ? compareModes(period.value, today.value, rolling.value) : []));

/** The choice ticked: Previous Period, where it equals Previous Year, ticks Previous Year. */
const ticked = computed(() => (period.value ? shownMode(chosen.value, period.value, today.value, rolling.value) : chosen.value));

const label = computed(() =>
    period.value && compare.value
        ? comparePillText(mode.value, period.value, compare.value, align.value, today.value, rolling.value)
        : '',
);

/** The compared dates on hover; against Today, to the hour they are read through. */
const title = computed(() =>
    props.hover && compare.value
        ? (compareHover(mode.value, compare.value, compareTime.value) ?? undefined)
        : undefined,
);

/** On away from Previous Period: Previous Year where it equals Previous Period is not. */
const applied = computed(
    () =>
        period.value !== null &&
        shownMode(mode.value, period.value, today.value, rolling.value) !==
            shownMode('previous', period.value, today.value, rolling.value),
);

const showsMatch = computed(() => period.value !== null && matchMoves(chosen.value, period.value, today.value, rolling.value));

function modeLabel(option: CompareMode): string {
    return option === 'custom' ? text.value.customRange : text.value.modes[option];
}

/** "Day of Week (7 Oct – 3 Nov 2025)": a Match By choice with its dates. */
function matchLabel(by: CompareAlign): string {
    if (!period.value) {
        return '';
    }

    return matchText(by, compareRangeFor(chosen.value, period.value, period.value, by, today.value, rolling.value));
}

function chooseMatch(next: CompareAlign) {
    applyCompare(chosen.value, undefined, next);
}

/** A custom range starts as Previous Period, from the first day with data. */
function startingCustom(): DateRange | null {
    if (!period.value || !compare.value) {
        return null;
    }

    if (mode.value === 'custom') {
        return compare.value;
    }

    const before = compareRangeFor('previous', period.value, compare.value, align.value, today.value, rolling.value);

    return isBeforeDay(before.start, earliest.value) ? normalizeRange(earliest.value, before.end) : before;
}

function choose(next: CompareMode) {
    if (next === 'custom') {
        chosen.value = 'custom';
        draft.value = startingCustom();

        return;
    }

    chosen.value = next;
    applyCompare(next);

    if (!period.value || !matchMoves(next, period.value, today.value, rolling.value)) {
        open.value = false;
    }
}

function apply() {
    open.value = false;

    if (draft.value) {
        applyCompare('custom', draft.value);
    }
}

/** × : back to Previous Period, matched as the period opens. */
function clear() {
    if (period.value) {
        applyCompare('previous', undefined, defaultAlign(period.value, today.value, rolling.value));
    }
}

function onEscape(event: KeyboardEvent) {
    if (editing.value) {
        event.preventDefault();
        editing.value = null;
    }
}
</script>

<template>
    <Popover v-if="compare" v-model:open="open">
        <FilterPill
            :icon="IconArrowsRightLeft"
            :label="label"
            :applied="applied"
            :open="open"
            :title="title"
            :clear-label="text.clearCompare"
            @clear="clear"
        />
        <PopoverContent
            align="start"
            :side-offset="8"
            :collision-padding="12"
            class="filter-pop filter-compare"
            :aria-label="text.compare"
            @escape-key-down="onEscape"
        >
            <button
                v-for="option in modes"
                :key="option"
                type="button"
                class="filter-opt"
                :class="{ 'is-sel': ticked === option }"
                :aria-pressed="ticked === option"
                @click="choose(option)"
            >
                {{ modeLabel(option) }}
                <IconCheck class="filter-opt-tick" aria-hidden="true" />
            </button>
            <div v-if="chosen === 'custom' && draft" class="filter-compare-custom">
                <DateRangeFields v-model="draft" v-model:editing="editing" :min="earliest" :max="today" :text="text" />
                <div class="filter-acts">
                    <button type="button" class="filter-btn filter-btn--ghost" @click="open = false">
                        {{ text.cancel }}
                    </button>
                    <button type="button" class="filter-btn filter-btn--primary" @click="apply">
                        {{ text.apply }}
                    </button>
                </div>
            </div>
            <div v-if="showsMatch" role="radiogroup" :aria-label="text.matchBy" class="filter-compare-match">
                <p class="filter-head">{{ text.matchBy }}</p>
                <label v-for="option in ALIGNS" :key="option" class="filter-match-opt">
                    <input
                        type="radio"
                        name="compare-match"
                        :value="option"
                        :checked="align === option"
                        @change="chooseMatch(option)"
                    />
                    {{ matchLabel(option) }}
                </label>
            </div>
        </PopoverContent>
    </Popover>
</template>
