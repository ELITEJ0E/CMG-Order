<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { computed } from 'vue';
import { figureCell, textCell } from '@/exportCells';
import { dayPartOf, dayPartTip, heatStep, hourHead, hourLabel, hourSpan, clockLabel } from '@/hours';
import { __, formatNumber, formatShare } from '@/i18n';
import { dayPartLabel } from '@/transactions';

/**
 * Member orders by weekday and hour (the Dashboard's `WeekdayHourHeat`, hi-fi v1.2's By Weekday and Hour; CDP hi-fi
 * v1.0 `habits.html` When Members Order): a cell for each hour of each weekday in five steps from the lowest to the
 * highest, the hours from the first to the last with an order, under the Day Parts, each day's share of the week in
 * a Share column (the prototype keeps v1.1's), and the range as the key. In the page's Excel export: a row a weekday,
 * its member orders in each hour shown, then its share of the week.
 */
const props = defineProps<{
    /** Weekday 1 is Monday. */
    cells: { weekday: number; hour: number; orders: number }[];
}>();

const WEEKDAYS = [__('Mon'), __('Tue'), __('Wed'), __('Thu'), __('Fri'), __('Sat'), __('Sun')];
const DAYS = [__('Monday'), __('Tuesday'), __('Wednesday'), __('Thursday'), __('Friday'), __('Saturday'), __('Sunday')];

const lookup = computed(() => new Map(props.cells.map((cell) => [`${cell.weekday}:${cell.hour}`, cell.orders])));
const span = computed(() => hourSpan(props.cells.map((cell) => cell.hour)));
const low = computed(() => Math.min(...props.cells.map((cell) => cell.orders)));
const high = computed(() => Math.max(...props.cells.map((cell) => cell.orders)));
const week = computed(() => props.cells.reduce((sum, cell) => sum + cell.orders, 0));

function cell(weekday: number, hour: number): number | undefined {
    return lookup.value.get(`${weekday}:${hour}`);
}

function dayShare(weekday: number): string {
    const day = props.cells.filter((each) => each.weekday === weekday).reduce((sum, each) => sum + each.orders, 0);

    return formatShare(week.value === 0 ? 0 : day / week.value);
}

/** Each Day Part over its hours in the span. */
const parts = computed(() =>
    span.value.reduce<{ part: string; column: number; hours: number }[]>((parts, hour, index) => {
        const part = dayPartOf(hour);
        const last = parts[parts.length - 1];

        if (last?.part === part) {
            last.hours++;
        } else {
            parts.push({ part, column: index + 2, hours: 1 });
        }

        return parts;
    }, []),
);

useExportSection(() =>
    props.cells.length === 0
        ? null
        : {
              columns: ['', ...span.value.map((hour) => clockLabel(hour)), __('Share')],
              rows: DAYS.map((day, row) => [
                  textCell(day),
                  ...span.value.map((hour) => {
                      const orders = cell(row + 1, hour);

                      return figureCell(orders === undefined ? null : formatNumber(orders));
                  }),
                  figureCell(dayShare(row + 1)),
              ]),
          },
);

const summary = computed(() => {
    const peak = props.cells.reduce((a, b) => (b.orders > a.orders ? b : a));

    return __('Member orders by weekday and hour, from :low to :high, highest on :day at :hour', {
        low: formatNumber(low.value),
        high: formatNumber(high.value),
        day: DAYS[peak.weekday - 1],
        hour: hourLabel(peak.hour),
    });
});
</script>

<template>
    <figure class="heat">
        <div class="heat-grid heat-grid--share" :style="{ '--heat-cols': span.length }" role="img" :aria-label="summary">
            <span
                v-for="part in parts"
                :key="part.part + part.column"
                class="heat-part"
                :style="{ gridColumn: `${part.column} / span ${part.hours}`, gridRow: 1 }"
                :title="dayPartTip(part.part)"
                aria-hidden="true"
            >
                {{ dayPartLabel(part.part) }}
            </span>
            <span v-for="(hour, index) in span" :key="`h${hour}`" class="heat-hour" :style="{ gridColumn: index + 2, gridRow: 2 }" aria-hidden="true">
                {{ hourHead(hour) }}
            </span>
            <span class="heat-share-head" :style="{ gridColumn: span.length + 2, gridRow: 2 }" aria-hidden="true">{{ __('Share') }}</span>
            <template v-for="(day, row) in WEEKDAYS" :key="day">
                <span class="heat-day" :style="{ gridRow: row + 3 }" aria-hidden="true">{{ day }}</span>
                <span
                    v-for="(hour, index) in span"
                    :key="`${day}${hour}`"
                    class="heat-cell"
                    :class="cell(row + 1, hour) ? `heat-cell--${heatStep(cell(row + 1, hour)!, low, high)}` : 'heat-cell--none'"
                    :style="{ gridColumn: index + 2, gridRow: row + 3 }"
                    :title="
                        __(':day :hour, :orders member orders', { day: DAYS[row], hour: clockLabel(hour), orders: formatNumber(cell(row + 1, hour) ?? 0) })
                    "
                />
                <span class="heat-share" :style="{ gridColumn: span.length + 2, gridRow: row + 3 }" aria-hidden="true">{{ dayShare(row + 1) }}</span>
            </template>
        </div>
        <figcaption class="heat-key">
            <span>{{ __(':count member orders', { count: formatNumber(low) }) }}</span>
            <i aria-hidden="true" />
            <span>{{ __(':count member orders', { count: formatNumber(high) }) }}</span>
        </figcaption>
    </figure>
</template>
