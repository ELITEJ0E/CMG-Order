import {
    dateText,
    dayMonthText,
    timeText,
    weekdayText,
} from '@/lib/date-text';

/** One of the person's past chats, as `/ask/history` lists it. */
export interface AskThread {
    id: number;
    /** Its first question, or the brief that question quoted. */
    label: string;
    /** When it was last asked or answered (ISO 8601). */
    lastAt: string;
    /** The chat the panel is in. */
    isCurrent: boolean;
}

export type AskHistoryGroup = 'today' | 'yesterday' | 'thisWeek' | 'earlier';

export interface AskHistorySection {
    group: AskHistoryGroup;
    rows: { thread: AskThread; time: string }[];
}

const ORDER: AskHistoryGroup[] = ['today', 'yesterday', 'thisWeek', 'earlier'];
const DAY_MS = 86_400_000;

function startOfDay(date: Date): Date {
    return new Date(date.getFullYear(), date.getMonth(), date.getDate());
}

/** Whole calendar days from `at` to `now`, by the local clock. */
function daysBefore(at: Date, now: Date): number {
    return Math.round(
        (startOfDay(now).getTime() - startOfDay(at).getTime()) / DAY_MS,
    );
}

/** Days since Monday, as an ISO week starts (Period and Comparison Guidelines, D7). */
function daysIntoWeek(date: Date): number {
    return (date.getDay() + 6) % 7;
}

function groupOf(at: Date, now: Date): AskHistoryGroup {
    const days = daysBefore(at, now);

    if (days <= 0) {
        return 'today';
    }

    if (days === 1) {
        return 'yesterday';
    }

    return days <= daysIntoWeek(now) ? 'thisWeek' : 'earlier';
}

/** A row's time (hi-fi v1.2 History): "11:42am" today or yesterday, "Mon" this week, else "28 Oct". */
function rowTime(at: Date, group: AskHistoryGroup): string {
    if (group === 'today' || group === 'yesterday') {
        return timeText(at.getHours(), at.getMinutes());
    }

    return group === 'thisWeek' ? weekdayText(at) : dayMonthText(at);
}

/**
 * History's sections (hi-fi v1.2): Today, Yesterday, Earlier this week and
 * Earlier, the latest first within each, empty sections left out.
 */
export function historySections(
    threads: AskThread[],
    now: Date = new Date(),
): AskHistorySection[] {
    const sections = new Map<AskHistoryGroup, AskHistorySection['rows']>();

    [...threads]
        .sort((a, b) => Date.parse(b.lastAt) - Date.parse(a.lastAt))
        .forEach((thread) => {
            const at = new Date(thread.lastAt);
            const group = groupOf(at, now);
            const rows = sections.get(group) ?? [];

            rows.push({ thread, time: rowTime(at, group) });
            sections.set(group, rows);
        });

    return ORDER.filter((group) => sections.has(group)).map((group) => ({
        group,
        rows: sections.get(group)!,
    }));
}

/**
 * When a chat began, over its thread (hi-fi v1.2): "Today, 11:42am",
 * "Yesterday, 4:30pm", else "16 Nov 2026, 9:15am".
 */
export function threadWhenText(
    startedAt: Date,
    now: Date = new Date(),
): { day: 'today' | 'yesterday' | null; text: string } {
    const time = timeText(startedAt.getHours(), startedAt.getMinutes());
    const days = daysBefore(startedAt, now);

    if (days <= 0) {
        return { day: 'today', text: time };
    }

    if (days === 1) {
        return { day: 'yesterday', text: time };
    }

    return { day: null, text: `${dateText(startedAt)}, ${time}` };
}
