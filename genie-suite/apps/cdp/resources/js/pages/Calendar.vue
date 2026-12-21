<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconX } from '@tabler/icons-vue';
import { computed, onMounted, ref, watch } from 'vue';
import { addDays, dayLabel, dayOfMonth, eventMatches, eventName, eventsOn, eventTitle, mondayOf, upcoming, weekBars } from '@/calendar';
import EventRows from '@/components/home/EventRows.vue';
import ListSearch from '@/components/list/ListSearch.vue';
import Panel from '@/components/page/Panel.vue';
import { __, formatLongDate, formatShortMonth, formatWeekday, formatWeekdayDay } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { rememberedLink } from '@/periodScope';
import type { CalendarEvent } from '@/types/cdp';

/**
 * The Calendar (CDP hi-fi v1.0 `calendar.html`), reached from Home's Coming Up: five weeks from this week's Monday as
 * a month grid, the agenda beside it. A day shows three events, a busier one two and "+N more"; an event over several
 * days is one bar across them, carrying on in the next week's row with square ends. Tapping a day lists its events in
 * the agenda under a day chip; the search keeps the events whose name or type holds every word and fades the rest in
 * the grid. Both sit in the address (`?d=`, `?q=`), replaced, so Back still leaves the page.
 */
const props = defineProps<{ today: string; events: CalendarEvent[] }>();

const LANES = 3;
const WEEKS = 5;

const start = computed(() => mondayOf(props.today));
const end = computed(() => addDays(start.value, WEEKS * 7 - 1));

const params = new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search);
const firstDay = params.get('d');
const day = ref<string | null>(firstDay && firstDay >= start.value && firstDay <= end.value ? firstDay : null);
const query = ref(params.get('q') ?? '');

const weeks = computed(() =>
    Array.from({ length: WEEKS }, (_, index) => {
        const monday = addDays(start.value, index * 7);

        return { monday, days: Array.from({ length: 7 }, (_, column) => addDays(monday, column)), ...weekBars(props.events, monday, LANES) };
    }),
);

const searching = computed(() => query.value.trim() !== '');

const agenda = computed(() => (day.value ? eventsOn(props.events, day.value) : upcoming(props.events, props.today)).filter((event) => eventMatches(event, query.value)));

const empty = computed(() => {
    const words = query.value.trim();

    if (day.value && words) {
        return __('No events on :day match ":query".', { day: formatWeekdayDay(day.value), query: words });
    }

    return day.value ? __('Nothing on :day.', { day: formatWeekdayDay(day.value) }) : words ? __('No events match ":query".', { query: words }) : __('Nothing scheduled in the next five weeks.');
});

const holidayOn = (date: string): boolean => props.events.some((event) => event.kind === 'holiday' && event.from <= date && date <= event.until);

/** The month's short name on the first day drawn and on each 1st. */
const monthOn = (date: string): string | null => (date === start.value || dayOfMonth(date) === 1 ? formatShortMonth(date.slice(0, 7)) : null);

const list = ref<HTMLElement | null>(null);

/** Picks a day, or lets it go; "+N more" always picks. Stacked, the agenda sits under the grid: bring it into view. */
function pick(date: string | null, always = false): void {
    day.value = date === null || (date === day.value && !always) ? null : date;

    if (day.value && window.matchMedia('(max-width: 1100px)').matches) {
        list.value?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }
}

// The day and the search in the address, replaced, keeping Inertia's page state.
onMounted(() => {
    watch(
        [day, query],
        () => {
            const url = new URL(window.location.href);
            url.searchParams.delete('d');
            url.searchParams.delete('q');

            if (day.value) {
                url.searchParams.set('d', day.value);
            }

            if (query.value.trim()) {
                url.searchParams.set('q', query.value.trim());
            }

            window.history.replaceState(window.history.state, '', url);
        },
        { immediate: true },
    );
});
</script>

<template>
    <CdpLayout :title="__('Calendar')" back-href="/">
        <Panel :title="__('Coming Up')" :description="__('Next five weeks: sends, voucher runs and public holidays')" data-test="calendar">
            <div class="cal-split">
                <div class="cal-grid" data-test="calendar-grid">
                    <div class="cal-head">
                        <span v-for="weekday in 7" :key="weekday">{{ formatWeekday(weekday) }}</span>
                    </div>
                    <div v-for="week in weeks" :key="week.monday" class="cal-week" :style="{ '--lanes': LANES }">
                        <template v-for="(date, column) in week.days" :key="date">
                            <button
                                type="button"
                                :class="['cal-day', { 'cal-day--first': column === 0, 'cal-day--past': date < today, 'cal-day--today': date === today, 'cal-day--hol': holidayOn(date), 'cal-day--sel': date === day }]"
                                :style="{ gridColumn: column + 1 }"
                                :aria-pressed="date === day"
                                :aria-label="dayLabel(formatLongDate(date), week.counts[column])"
                                :data-day="date"
                                @click="pick(date)"
                            >
                                <span class="cal-day-n">{{ dayOfMonth(date) }}</span>
                                <span v-if="monthOn(date)" class="cal-day-m">{{ monthOn(date) }}</span>
                            </button>
                            <button
                                v-if="week.hidden[column] > 0"
                                type="button"
                                class="cal-more"
                                :style="{ gridColumn: column + 1, gridRow: LANES + 1 }"
                                :aria-label="__(':count more on :day', { count: week.hidden[column], day: formatLongDate(date) })"
                                @click="pick(date, true)"
                            >
                                {{ __('+:count more', { count: week.hidden[column] }) }}
                            </button>
                        </template>
                        <component
                            :is="bar.event.href ? Link : 'div'"
                            v-for="bar in week.bars.filter((each) => each.shown)"
                            :key="`${bar.event.kind}-${bar.event.from}-${bar.event.name}`"
                            :href="bar.event.href === null ? undefined : rememberedLink(bar.event.href)"
                            :class="[
                                'cal-bar',
                                `cal-bar--${bar.event.kind}`,
                                { 'cal-bar--cut-start': bar.cutStart, 'cal-bar--cut-end': bar.cutEnd, 'cal-bar--dim': searching && !eventMatches(bar.event, query) },
                            ]"
                            :style="{ gridColumn: `${bar.column + 1} / span ${bar.span}`, gridRow: bar.lane + 2 }"
                            :title="eventTitle(bar.event)"
                            data-test="calendar-bar"
                        >
                            {{ eventName(bar.event) }}
                        </component>
                    </div>
                </div>

                <div ref="list" class="cal-agenda">
                    <div class="cal-tools">
                        <ListSearch v-model="query" :placeholder="__('Search events')" class="cal-search" data-test="calendar-search" />
                        <span v-if="day" class="ev-chip" data-test="calendar-day">
                            {{ formatWeekdayDay(day) }}
                            <button type="button" class="ev-chip-clear" :aria-label="__('Show every day')" @click="pick(null)"><IconX aria-hidden="true" /></button>
                        </span>
                    </div>
                    <div aria-live="polite">
                        <EventRows v-if="agenda.length > 0" :events="agenda" :today="today" :no-when="day !== null" />
                        <p v-else class="data-tbl-empty">{{ empty }}</p>
                    </div>
                </div>
            </div>
        </Panel>
    </CdpLayout>
</template>
