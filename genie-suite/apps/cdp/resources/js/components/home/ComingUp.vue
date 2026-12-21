<script setup lang="ts">
import { IconX } from '@tabler/icons-vue';
import { computed, nextTick, ref } from 'vue';
import { addDays, dayLabel, dayOfMonth, eventsOn, eventTitle, mondayOf, nextEvents } from '@/calendar';
import Panel from '@/components/page/Panel.vue';
import { __, formatLongDate, formatWeekday, formatWeekdayDay } from '@/i18n';
import type { CalendarEvent } from '@/types/cdp';
import EventRows from './EventRows.vue';

/**
 * Home's Coming Up (CDP hi-fi `home.html`, Ivy 17 Nov): this week as day numbers (today filled, a holiday's number
 * rose, past days faded, a dot an event, three at most), then the next five events. Tapping a day lists that day's
 * events in place under a day chip; tapping it again, or the chip's clear, lists the next five again. The card opens
 * the Calendar.
 */
const props = defineProps<{ events: CalendarEvent[]; today: string }>();

const NEXT = 5;

const picked = ref<string | null>(null);
const strip = ref<HTMLElement | null>(null);

const week = computed(() => {
    const monday = mondayOf(props.today);

    return Array.from({ length: 7 }, (_, index) => {
        const day = addDays(monday, index);
        const on = eventsOn(props.events, day);

        return {
            day,
            name: formatWeekday(index + 1),
            on,
            holiday: on.some((event) => event.kind === 'holiday'),
            title: on.map(eventTitle).join('\n'),
        };
    });
});

const next = computed(() => nextEvents(props.events, props.today, NEXT));
const onPicked = computed(() => (picked.value ? eventsOn(props.events, picked.value) : []));

/** Picks a day, or lets it go; the keyboard stays on the day tapped. */
async function pick(day: string | null): Promise<void> {
    const was = picked.value;
    picked.value = day === null || day === picked.value ? null : day;
    await nextTick();
    strip.value?.querySelector<HTMLButtonElement>(`[data-day="${picked.value ?? was ?? ''}"]`)?.focus({ preventScroll: true });
}
</script>

<template>
    <Panel :title="__('Coming Up')" href="/calendar" data-test="coming-up">
        <template #actions>
            <span v-if="picked" class="ev-chip" data-test="coming-up-day">
                {{ formatWeekdayDay(picked) }}
                <button type="button" class="ev-chip-clear" :aria-label="__('Show the next events again')" @click="pick(null)"><IconX aria-hidden="true" /></button>
            </span>
        </template>

        <div ref="strip" class="ev-week">
            <button
                v-for="day in week"
                :key="day.day"
                type="button"
                :class="['ev-day', { 'ev-day--today': day.day === today, 'ev-day--hol': day.holiday, 'ev-day--past': day.day < today, 'ev-day--sel': day.day === picked }]"
                :data-day="day.day"
                :aria-pressed="day.day === picked"
                :title="day.title || undefined"
                :aria-label="dayLabel(formatLongDate(day.day), day.on.length)"
                @click="pick(day.day)"
            >
                <span class="ev-day-name">{{ day.name }}</span>
                <span class="ev-day-n">{{ dayOfMonth(day.day) }}</span>
                <span class="ev-dots">
                    <span v-for="(event, index) in day.on.slice(0, 3)" :key="index" :class="['ev-dot', `ev-dot--${event.kind}`]" />
                </span>
            </button>
        </div>

        <div aria-live="polite">
            <template v-if="picked">
                <EventRows v-if="onPicked.length > 0" :events="onPicked" :today="today" no-when />
                <p v-else class="data-tbl-empty">{{ __('Nothing on :day.', { day: formatWeekdayDay(picked) }) }}</p>
            </template>
            <template v-else>
                <EventRows v-if="next.rows.length > 0" :events="next.rows" :today="today" :more="next.more ? { ...next.more, href: '/calendar' } : null" />
                <p v-else class="data-tbl-empty">{{ __('Nothing scheduled yet.') }}</p>
            </template>
        </div>
    </Panel>
</template>
