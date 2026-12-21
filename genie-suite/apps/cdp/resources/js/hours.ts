import { dayPartLabel } from '@/transactions';

/**
 * Hours of the trading day for When Members Order (the Dashboard's `lib/hours.ts`, on the CDP's own Day Parts: the
 * warehouse's `cdp_day_part`, on prototype v1.1's hours). The day runs from 07:00, when Breakfast starts, to 06:00 the
 * next morning, so a late order sits after the evening, on its business day's row, not before breakfast.
 */
export const DAY_START = 7;

/**
 * The CDP's Day Parts by their first hour. Lunch starts at 11:00, not v1.1's 11:30, and Late night runs from 21:00 to
 * 07:00, not to close, so every hour has a Day Part.
 */
export const DAY_PARTS: { part: string; from: number }[] = [
    { part: 'breakfast', from: DAY_START },
    { part: 'lunch', from: 11 },
    { part: 'tea', from: 15 },
    { part: 'dinner', from: 17 },
    { part: 'supper', from: 21 },
];

/** The hour's place in the trading day: 07:00 is 0, 06:00 is 23. */
export function dayPosition(hour: number): number {
    return (hour - DAY_START + 24) % 24;
}

/** Every hour from the first to the last with a figure, in trading-day order: the hours the outlets were open. */
export function hourSpan(hours: number[]): number[] {
    if (hours.length === 0) {
        return [];
    }

    const positions = hours.map(dayPosition);
    const first = Math.min(...positions);
    const last = Math.max(...positions);

    return Array.from({ length: last - first + 1 }, (_, i) => (first + i + DAY_START) % 24);
}

/** "7am", "12pm", "10pm". */
export function hourLabel(hour: number): string {
    const twelve = hour % 12 === 0 ? 12 : hour % 12;

    return `${twelve}${hour < 12 ? 'am' : 'pm'}`;
}

/** "7:00am": the grid's tips. */
export function clockLabel(hour: number): string {
    return hourLabel(hour).replace(/(am|pm)$/, ':00$1');
}

/** "07", "13", "00": the grid's column heads. */
export function hourHead(hour: number): string {
    return String(hour).padStart(2, '0');
}

/** The Day Part an hour is in. */
export function dayPartOf(hour: number): string {
    const position = dayPosition(hour);

    return DAY_PARTS.findLast((part) => dayPosition(part.from) <= position)?.part ?? 'supper';
}

/** A Day Part's name and hours, as the band's tip: "Breakfast: 7:00am – 11:00am". */
export function dayPartTip(part: string): string {
    const index = DAY_PARTS.findIndex((each) => each.part === part);
    const next = DAY_PARTS[(index + 1) % DAY_PARTS.length];

    return `${dayPartLabel(part)}: ${clockLabel(DAY_PARTS[index].from)} – ${clockLabel(next.from)}`;
}

/** Which of five steps a value falls in between the lowest and highest: 1 to 5. */
export function heatStep(value: number, low: number, high: number): number {
    if (high <= low) {
        return 3;
    }

    return Math.min(5, Math.max(1, Math.ceil(((value - low) / (high - low)) * 5)));
}
