<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { numberCell, textCell } from '@genie/ui/lib/page-export';
import { computed } from 'vue';
import { __ } from '@/i18n';
import { axisTicks, hourLabel, hourSpan } from '@/lib/hours';
import type { HourFigureData } from '@/types/generated/Operations';

/**
 * A time through the day (hi-fi v0.1 "By Hour"): a column per hour on a scale
 * of minutes from zero, the period's average as a dashed line across them,
 * and the hours slower than it drawn darker.
 */
const props = defineProps<{
    /** The measure, heading its column in the Excel export. */
    label: string;
    hours: HourFigureData[];
    /** The period's average, in seconds. */
    average: number;
    /** A figure as text, for the average and each column's title. */
    format: (seconds: number) => string;
}>();

const byHour = computed(
    () => new Map(props.hours.map((figure) => [figure.hour, figure])),
);
const span = computed(() => hourSpan(props.hours.map((f) => f.hour)));

/** The scale in whole minutes. */
const ticks = computed(() =>
    axisTicks(Math.max(props.average, ...props.hours.map((f) => f.value)) / 60),
);
const top = computed(() => (ticks.value.at(-1) ?? 1) * 60);

function height(seconds: number): string {
    return `${top.value > 0 ? (seconds / top.value) * 100 : 0}%`;
}

/**
 * The columns in the Excel export: a row an hour, as each column's title
 * reads (an hour without orders says so), then the average.
 */
useExportSection(() => {
    if (span.value.length === 0) {
        return null;
    }

    const cell = (seconds: number) =>
        numberCell(seconds, props.format(seconds));

    return {
        title: __('By Hour'),
        columns: [__('Hour'), props.label],
        rows: [
            ...span.value.map((hour) => {
                const figure = byHour.value.get(hour);

                return [
                    textCell(hourLabel(hour)),
                    figure ? cell(figure.value) : textCell(__('No orders')),
                ];
            }),
            [{ value: __('Average'), bold: true }, cell(props.average)],
        ],
    };
});

/** Every third hour is labelled, from the first. */
function labelled(index: number): boolean {
    return index % 3 === 0;
}
</script>

<template>
    <figure class="hour-cols">
        <figcaption class="hour-cols-key">
            <i aria-hidden="true" />
            {{ __('Average :value', { value: format(average) }) }}
        </figcaption>
        <div class="hour-cols-plot">
            <div class="hour-cols-axis" aria-hidden="true">
                <span
                    v-for="tick in ticks"
                    :key="tick"
                    :style="{ bottom: height(tick * 60) }"
                >
                    {{ __(':count min', { count: String(tick) }) }}
                </span>
            </div>
            <div class="hour-cols-area">
                <i
                    v-for="tick in ticks"
                    :key="tick"
                    class="hour-cols-grid"
                    :style="{ bottom: height(tick * 60) }"
                    aria-hidden="true"
                />
                <i
                    class="hour-cols-avg"
                    :style="{ bottom: height(average) }"
                    aria-hidden="true"
                />
                <div class="hour-cols-bars" role="list">
                    <div
                        v-for="(hour, index) in span"
                        :key="hour"
                        class="hour-cols-slot"
                        role="listitem"
                        :aria-label="`${hourLabel(hour)}: ${byHour.get(hour) ? format(byHour.get(hour)!.value) : __('No orders')}`"
                        :title="`${hourLabel(hour)}: ${byHour.get(hour) ? format(byHour.get(hour)!.value) : __('No orders')}`"
                    >
                        <i
                            v-if="byHour.get(hour)"
                            class="hour-cols-bar"
                            :class="{
                                'is-over': byHour.get(hour)!.value > average,
                            }"
                            :style="{ height: height(byHour.get(hour)!.value) }"
                        />
                        <span class="hour-cols-x" aria-hidden="true">
                            {{ labelled(index) ? hourLabel(hour) : '' }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </figure>
</template>
