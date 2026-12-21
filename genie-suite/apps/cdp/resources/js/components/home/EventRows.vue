<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { eventName, eventTitle, multiDay, startOf, whenLabel } from '@/calendar';
import { __, formatWeekdayDay } from '@/i18n';
import { rememberedLink } from '@/periodScope';
import type { CalendarEvent } from '@/types/cdp';
import RecordTile from './RecordTile.vue';

/**
 * Agenda rows (`calendar-kit.js` `rows`), Coming Up's and the Calendar's: one line each, the day, the type's tile,
 * the event, and for an event over several days "Until <its last day>". Several events on one day show the day once;
 * an event already running is listed under today. A day's own list (`noWhen`) drops the day. Each event opens its
 * record; a holiday opens nothing. `more` ends a list cut short: "+2 more on Tue 3 Nov", opening the Calendar.
 */
const props = defineProps<{
    events: CalendarEvent[];
    today: string;
    noWhen?: boolean;
    more?: { count: number; day: string; href: string } | null;
}>();

/** The day each row shows, blank under the first of its day. */
function whens(): string[] {
    let previous = '';

    return props.events.map((event) => {
        const start = startOf(event, props.today);
        const shown = start === previous ? '' : whenLabel(start, props.today);
        previous = start;

        return shown;
    });
}
</script>

<template>
    <div class="ev-rows">
        <component
            :is="event.href ? Link : 'div'"
            v-for="(event, index) in events"
            :key="`${event.kind}-${event.from}-${event.name}-${index}`"
            :href="event.href === null ? undefined : rememberedLink(event.href)"
            :class="['ev-row', { 'ev-row--nw': noWhen }]"
            data-test="event-row"
        >
            <span v-if="!noWhen" :class="['ev-when', { 'ev-when--now': startOf(event, today) === today }]">{{ whens()[index] }}</span>
            <RecordTile :kind="event.kind" />
            <span class="ev-name" :title="eventTitle(event)">{{ eventName(event) }}</span>
            <span class="ev-until">{{ multiDay(event) ? __('Until :day', { day: formatWeekdayDay(event.until) }) : '' }}</span>
        </component>
        <Link v-if="more" :href="more.href" class="ev-row ev-row--more" data-test="event-more">
            <span />
            <span />
            <span>{{ __('+:count more on :day', { count: more.count, day: formatWeekdayDay(more.day) }) }}</span>
            <span />
        </Link>
    </div>
</template>
