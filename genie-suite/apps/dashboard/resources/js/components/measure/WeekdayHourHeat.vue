<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { numberCell, textCell } from '@genie/ui/lib/page-export';
import { computed } from 'vue';
import { __ } from '@/i18n';
import {
    daypartOf,
    heatStep,
    hourHead,
    hourLabel,
    hourSpan,
} from '@/lib/hours';
import type { HourFigureData } from '@/types/generated/Operations';

/**
 * A time by weekday and hour (hi-fi v0.1 "Weekday and Hour"): a cell for each
 * hour of each weekday, in five steps from the period's lowest to its
 * highest, under the dayparts, with the range as the key.
 */
const props = defineProps<{
    /** The measure, naming the grid in the Excel export. */
    label: string;
    cells: HourFigureData[];
    format: (seconds: number) => string;
}>();

const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

const lookup = computed(
    () =>
        new Map(
            props.cells.map((cell) => [`${cell.weekday}:${cell.hour}`, cell]),
        ),
);
const span = computed(() => hourSpan(props.cells.map((c) => c.hour)));
const low = computed(() => Math.min(...props.cells.map((c) => c.value)));
const high = computed(() => Math.max(...props.cells.map((c) => c.value)));

/** The grid in the Excel export: a row a weekday, a column an hour, as drawn. */
useExportSection(() => {
    if (props.cells.length === 0) {
        return null;
    }

    return {
        title: __(':measure by Weekday and Hour', { measure: props.label }),
        columns: [__('Day'), ...span.value.map(hourHead)],
        rows: WEEKDAYS.map((day, index) => [
            textCell(__(day)),
            ...span.value.map((hour) => {
                const figure = cell(index + 1, hour);

                return figure
                    ? numberCell(figure.value, props.format(figure.value))
                    : textCell(null);
            }),
        ]),
    };
});

/** A label where each daypart begins in the span, the first included. */
const parts = computed(() =>
    span.value
        .map((hour, index) => ({
            label: daypartOf(hour),
            column: index + 2,
            starts:
                index === 0 ||
                daypartOf(span.value[index - 1]) !== daypartOf(hour),
        }))
        .filter((part) => part.starts),
);

/** What the grid shows, for a screen reader: the range and where it peaks. */
const summary = computed(() => {
    const peak = props.cells.reduce((a, b) => (b.value > a.value ? b : a));

    return __(
        'By weekday and hour, from :low to :high, highest on :day at :hour',
        {
            low: props.format(low.value),
            high: props.format(high.value),
            day: __(WEEKDAYS[(peak.weekday ?? 1) - 1]),
            hour: hourLabel(peak.hour),
        },
    );
});

function cell(weekday: number, hour: number) {
    return lookup.value.get(`${weekday}:${hour}`);
}
</script>

<template>
    <figure class="heat">
        <div
            class="heat-grid"
            :style="{ '--heat-cols': span.length }"
            role="img"
            :aria-label="summary"
        >
            <span
                v-for="part in parts"
                :key="part.label"
                class="heat-part"
                :style="{ gridColumn: `${part.column} / span 1`, gridRow: 1 }"
                aria-hidden="true"
            >
                {{ __(part.label) }}
            </span>
            <span
                v-for="(hour, index) in span"
                :key="`h${hour}`"
                class="heat-hour"
                :style="{ gridColumn: index + 2, gridRow: 2 }"
                aria-hidden="true"
            >
                {{ hourHead(hour) }}
            </span>
            <template v-for="(day, row) in WEEKDAYS" :key="day">
                <span
                    class="heat-day"
                    :style="{ gridRow: row + 3 }"
                    aria-hidden="true"
                >
                    {{ __(day) }}
                </span>
                <span
                    v-for="(hour, index) in span"
                    :key="`${day}${hour}`"
                    class="heat-cell"
                    :class="
                        cell(row + 1, hour)
                            ? `heat-cell--${heatStep(cell(row + 1, hour)!.value, low, high)}`
                            : 'heat-cell--none'
                    "
                    :style="{ gridColumn: index + 2, gridRow: row + 3 }"
                    :title="`${__(day)} ${hourLabel(hour)}: ${cell(row + 1, hour) ? format(cell(row + 1, hour)!.value) : __('No orders')}`"
                />
            </template>
        </div>
        <figcaption class="heat-key">
            <span>{{ format(low) }}</span>
            <i aria-hidden="true" />
            <span>{{ format(high) }}</span>
        </figcaption>
    </figure>
</template>
