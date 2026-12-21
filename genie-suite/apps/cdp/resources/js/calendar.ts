import { __, formatWeekdayDay } from '@/i18n';
import type { CalendarEvent } from '@/types/cdp';

/**
 * The events Home's Coming Up and the Calendar draw, and how both draw them (CDP hi-fi `calendar-kit.js`), so an
 * event's colour, its "when" and its row read the same on each. Days are calendar dates (`2026-11-25`), the
 * Malaysian day. Call the labels during render, like __().
 */

/** The day `days` after a calendar date. */
export function addDays(day: string, days: number): string {
    const date = new Date(`${day}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + days);

    return date.toISOString().slice(0, 10);
}

/** The days from one calendar date to another. */
export function daysBetween(from: string, to: string): number {
    return Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86_400_000);
}

/** The Monday of a day's week: the calendar's weeks start on Monday. */
export function mondayOf(day: string): string {
    return addDays(day, -((new Date(`${day}T00:00:00Z`).getUTCDay() + 6) % 7));
}

/** The day of the month, 1 to 31. */
export function dayOfMonth(day: string): number {
    return Number(day.slice(8, 10));
}

export const multiDay = (event: CalendarEvent): boolean => event.until !== event.from;

export const isOn = (event: CalendarEvent, day: string): boolean => event.from <= day && day <= event.until;

/** The events on a day, those running across it included. */
export function eventsOn(events: CalendarEvent[], day: string): CalendarEvent[] {
    return events.filter((event) => isOn(event, day));
}

/** The events still to come or running on `today`, soonest first. */
export function upcoming(events: CalendarEvent[], today: string): CalendarEvent[] {
    return events.filter((event) => event.until >= today);
}

/** The day a row is listed under: an event already running is listed under today. */
export function startOf(event: CalendarEvent, today: string): string {
    return event.from < today && event.until >= today ? today : event.from;
}

/** "Today", "Tomorrow", else "Tue 3 Nov". */
export function whenLabel(day: string, today: string): string {
    const days = daysBetween(today, day);

    return days === 0 ? __('Today') : days === 1 ? __('Tomorrow') : formatWeekdayDay(day);
}

/** A holiday's states, short: "(Johor, Kedah)", "(Johor, Kedah and 5 more states)"; nothing for a national one. */
function statesNote(states: string[]): string {
    if (states.length === 0) {
        return '';
    }

    return states.length <= 2
        ? __('(:states)', { states: states.join(', ') })
        : states.length === 3
          ? __('(:states and 1 more state)', { states: states.slice(0, 2).join(', ') })
          : __('(:states and :count more states)', { states: states.slice(0, 2).join(', '), count: states.length - 2 });
}

/** A day's label for assistive tech: the day, and how many events it has. */
export function dayLabel(longDay: string, count: number): string {
    if (count === 0) {
        return longDay;
    }

    return count === 1 ? __(':day, 1 event', { day: longDay }) : __(':day, :count events', { day: longDay, count });
}

/** The name a row or a bar shows: a state holiday says where. */
export function eventName(event: CalendarEvent): string {
    const note = statesNote(event.states);

    return note === '' ? event.name : `${event.name} ${note}`;
}

/** The type's name: "Campaign", "Voucher", "Public holiday". */
export function kindLabel(event: CalendarEvent): string {
    return { campaign: __('Campaign'), voucher: __('Voucher'), holiday: __('Public holiday') }[event.kind];
}

/** The full line a row or a bar carries in its title: the type, the name, every state, the days. */
export function eventTitle(event: CalendarEvent): string {
    const states = event.states.length > 0 ? ` (${event.states.join(', ')})` : '';
    const days = multiDay(event) ? __(', :from to :until', { from: formatWeekdayDay(event.from), until: formatWeekdayDay(event.until) }) : '';

    const provisional = event.provisional ? __(' (date may change)') : '';

    return `${kindLabel(event)}: ${event.name}${states}${days}${provisional}`;
}

/** The words the Calendar's search reads in an event: its name, its states and its type. */
export function eventMatches(event: CalendarEvent, query: string): boolean {
    const hay = `${eventName(event)} ${event.states.join(' ')} ${kindLabel(event)}`.toLowerCase();

    return query
        .trim()
        .toLowerCase()
        .split(/\s+/)
        .filter((word) => word !== '')
        .every((word) => hay.includes(word));
}

/**
 * The next `count` events (Home's Coming Up), and when the cut leaves out more of the last row's day, how many and
 * which day, so a busy day never looks finished when it is not.
 */
export function nextEvents(events: CalendarEvent[], today: string, count: number): { rows: CalendarEvent[]; more: { count: number; day: string } | null } {
    const all = upcoming(events, today);
    const rows = all.slice(0, count);
    const last = rows.at(-1);

    if (!last) {
        return { rows, more: null };
    }

    const day = startOf(last, today);
    const more = all.slice(count).filter((event) => startOf(event, today) === day).length;

    return { rows, more: more > 0 ? { count: more, day } : null };
}

/** One week's bar: its event cut to the week, the day it starts on (0 Monday) and how many days it spans. */
export type WeekBar = { event: CalendarEvent; column: number; span: number; lane: number; cutStart: boolean; cutEnd: boolean; shown: boolean };

/**
 * A week of the Calendar's grid (`calendar.html` `weekRow`), as a month view draws it: the events touching the week
 * cut to it, each in the first lane free from its first day; a day shows `lanes` events, a busier one `lanes - 1`
 * and "+N more".
 */
export function weekBars(events: CalendarEvent[], monday: string, lanes: number): { bars: WeekBar[]; hidden: number[]; counts: number[] } {
    const sunday = addDays(monday, 6);
    const bars: WeekBar[] = events
        .filter((event) => event.from <= sunday && event.until >= monday)
        .map((event) => {
            const from = event.from < monday ? monday : event.from;
            const until = event.until > sunday ? sunday : event.until;

            return { event, column: daysBetween(monday, from), span: daysBetween(from, until) + 1, lane: 0, cutStart: event.from < monday, cutEnd: event.until > sunday, shown: true };
        })
        .sort((a, b) => a.column - b.column || b.span - a.span);

    const laneEnds: number[] = [];
    const counts = [0, 0, 0, 0, 0, 0, 0];
    const hidden = [0, 0, 0, 0, 0, 0, 0];

    for (const bar of bars) {
        let lane = 0;

        while (laneEnds[lane] !== undefined && laneEnds[lane] >= bar.column) {
            lane++;
        }

        bar.lane = lane;
        laneEnds[lane] = bar.column + bar.span - 1;

        for (let day = bar.column; day < bar.column + bar.span; day++) {
            counts[day]++;
        }
    }

    for (const bar of bars) {
        const days = Array.from({ length: bar.span }, (_, index) => bar.column + index);
        const fits = days.every((day) => counts[day] <= lanes);
        bar.shown = bar.lane < lanes - 1 || (bar.lane === lanes - 1 && fits);

        if (!bar.shown) {
            days.forEach((day) => hidden[day]++);
        }
    }

    return { bars, hidden, counts };
}
