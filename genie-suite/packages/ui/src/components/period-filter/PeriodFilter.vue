<script setup lang="ts">
import { IconCalendar, IconCheck, IconChevronLeft, IconChevronRight } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import type { DateRange, PeriodKind, PeriodPresetId } from '../../lib/period';
import {
    PERIOD_PRESET_GROUPS,
    periodHover,
    periodKind,
    periodPresetRange,
    periodText,
    stepPeriod,
    stepUnit,
} from '../../lib/period';
import { Popover, PopoverContent } from '../popover';
import DateRangeFields from './DateRangeFields.vue';
import FilterPill from './FilterPill.vue';
import { usePeriodScope } from './scope';

/**
 * The Period pill (Period and Comparison Guidelines §5): the period's name, or its dates for a dated period, with the
 * exact dates on hover where the name doesn't give them; ‹ › to step a day, a month or a year; a popover of presets
 * beside From and To. A preset or picked dates wait for Apply; ‹ › and the x apply at once. The x returns to the
 * scope's default period. It reads and changes the period an ancestor provides (`providePeriodScope`).
 */
const props = withDefaults(
    defineProps<{
        /** The exact dates as the pill's tooltip (the Dashboard); the CDP's prototype has none. */
        hover?: boolean;
    }>(),
    { hover: true },
);

const { today, todayTime, earliest, availableText, period, defaultPeriod, applyPeriod, text } = usePeriodScope();

const open = ref(false);
const editing = ref<'from' | 'to' | null>(null);
const draft = ref<DateRange | null>(null);
/** The highlighted preset, or Custom range once dates are picked. */
const chosen = ref<PeriodKind>('custom');

watch(open, (isOpen) => {
    if (isOpen && period.value) {
        draft.value = period.value;
        chosen.value = periodKind(period.value, today.value);
        editing.value = null;
    }
});

const kind = computed(() => (period.value ? periodKind(period.value, today.value) : 'custom'));

function nameOf(range: DateRange, of: PeriodKind): string {
    return of in text.value.presets ? text.value.presets[of as PeriodPresetId] : periodText(range, of);
}

const label = computed(() => (period.value ? nameOf(period.value, kind.value) : ''));

const title = computed(
    () => (props.hover && period.value && periodHover(period.value, kind.value, todayTime.value)) || undefined,
);

const applied = computed(
    () =>
        !!period.value &&
        !!defaultPeriod.value &&
        (period.value.start.getTime() !== defaultPeriod.value.start.getTime() ||
            period.value.end.getTime() !== defaultPeriod.value.end.getTime()),
);

const unit = computed(() => stepUnit(kind.value));
const back = computed(() => (period.value ? stepPeriod(period.value, -1, today.value, earliest.value) : null));
const forward = computed(() => (period.value ? stepPeriod(period.value, 1, today.value, earliest.value) : null));

function step(range: DateRange | null) {
    if (range) {
        applyPeriod(range);
    }
}

function choose(id: PeriodPresetId) {
    draft.value = periodPresetRange(id, today.value);
    chosen.value = id;
    editing.value = null;
}

function chooseCustom() {
    chosen.value = 'custom';
    editing.value = 'from';
}

/** A preset chosen goes with its name, so the app can keep it rolling; dates picked go as dates. */
function apply() {
    open.value = false;

    if (draft.value) {
        applyPeriod(draft.value, chosen.value in text.value.presets ? (chosen.value as PeriodPresetId) : undefined);
    }
}

/** The x returns to the default period, as its preset where it is one. */
function clear() {
    if (defaultPeriod.value) {
        const preset = periodKind(defaultPeriod.value, today.value);

        applyPeriod(defaultPeriod.value, preset in text.value.presets ? (preset as PeriodPresetId) : undefined);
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
    <Popover v-if="period" v-model:open="open">
        <FilterPill
            :icon="IconCalendar"
            :label="label"
            :applied="applied"
            :open="open"
            :title="title"
            :clear-label="text.clearPeriod"
            @clear="clear"
        >
            <template v-if="unit" #steps>
                <span class="filter-pill-steps">
                    <button
                        type="button"
                        class="filter-pill-step"
                        :aria-label="text.steps[unit].back"
                        :disabled="!back"
                        @click="step(back)"
                    >
                        <IconChevronLeft aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        class="filter-pill-step"
                        :aria-label="text.steps[unit].forward"
                        :disabled="!forward"
                        @click="step(forward)"
                    >
                        <IconChevronRight aria-hidden="true" />
                    </button>
                </span>
            </template>
        </FilterPill>
        <PopoverContent
            align="start"
            :side-offset="8"
            :collision-padding="12"
            class="filter-pop filter-period"
            :aria-label="text.period"
            @escape-key-down="onEscape"
        >
            <div class="filter-period-presets">
                <template v-for="(group, index) in PERIOD_PRESET_GROUPS" :key="index">
                    <button
                        v-for="id in group"
                        :key="id"
                        type="button"
                        class="filter-opt"
                        :class="{ 'is-sel': chosen === id }"
                        :aria-pressed="chosen === id"
                        @click="choose(id)"
                    >
                        {{ text.presets[id] }}
                        <IconCheck class="filter-opt-tick" aria-hidden="true" />
                    </button>
                    <span class="filter-sep" aria-hidden="true" />
                </template>
                <button
                    type="button"
                    class="filter-opt"
                    :class="{ 'is-sel': chosen === 'custom' }"
                    :aria-pressed="chosen === 'custom'"
                    @click="chooseCustom"
                >
                    {{ text.customRange }}
                    <IconCheck class="filter-opt-tick" aria-hidden="true" />
                </button>
            </div>
            <div v-if="draft" class="filter-period-side">
                <DateRangeFields
                    v-model="draft"
                    v-model:editing="editing"
                    :min="earliest"
                    :max="today"
                    :text="text"
                    @picked="chosen = 'custom'"
                />
                <p v-if="availableText" class="filter-available">
                    {{ availableText }}
                </p>
                <div class="filter-acts">
                    <button type="button" class="filter-btn filter-btn--ghost" @click="open = false">
                        {{ text.cancel }}
                    </button>
                    <button type="button" class="filter-btn filter-btn--primary" @click="apply">
                        {{ text.apply }}
                    </button>
                </div>
            </div>
        </PopoverContent>
    </Popover>
</template>
