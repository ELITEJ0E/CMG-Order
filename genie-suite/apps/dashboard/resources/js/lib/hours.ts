/**
 * Hours of the trading day for the hourly charts (hi-fi v0.1 "By Hour" and
 * "Weekday and Hour"). The day runs from 06:00, when Breakfast starts, to
 * 05:00 the next morning, so a late night sits after dinner, not before
 * breakfast.
 */
export const DAY_START = 6;

/** The hour's place in the trading day: 06:00 is 0, 05:00 is 23. */
export function dayPosition(hour: number): number {
    return (hour - DAY_START + 24) % 24;
}

/** Every hour from the first to the last with a figure, in trading-day order. */
export function hourSpan(hours: number[]): number[] {
    if (hours.length === 0) {
        return [];
    }

    const positions = hours.map(dayPosition);
    const first = Math.min(...positions);
    const last = Math.max(...positions);

    return Array.from(
        { length: last - first + 1 },
        (_, i) => (first + i + DAY_START) % 24,
    );
}

/** "7am", "12pm", "10pm". */
export function hourLabel(hour: number): string {
    const twelve = hour % 12 === 0 ? 12 : hour % 12;

    return `${twelve}${hour < 12 ? 'am' : 'pm'}`;
}

/** "07", "13", "00": the heat grid's column heads. */
export function hourHead(hour: number): string {
    return String(hour).padStart(2, '0');
}

/** The dayparts of `SalesMixLens`, by their first hour (hi-fi v0.1, HITL 18 b). */
export const DAYPARTS: { label: string; from: number }[] = [
    { label: 'Breakfast', from: DAY_START },
    { label: 'Lunch', from: 11 },
    { label: 'Tea', from: 15 },
    { label: 'Dinner', from: 18 },
    { label: 'Late', from: 22 },
];

/** The daypart an hour is in; any hour from 22:00 to 05:00 is Late. */
export function daypartOf(hour: number): string {
    const position = dayPosition(hour);

    return (
        DAYPARTS.findLast((part) => dayPosition(part.from) <= position)
            ?.label ?? 'Late'
    );
}

/** A daypart's hours, "6am – 11am"; undefined for a name that is not one. */
export function daypartHours(label: string): string | undefined {
    const index = DAYPARTS.findIndex((part) => part.label === label);

    if (index === -1) {
        return undefined;
    }

    const next = DAYPARTS[(index + 1) % DAYPARTS.length];

    return `${hourLabel(DAYPARTS[index].from)} – ${hourLabel(next.from)}`;
}

/** Round steps for an axis from zero: 1, 2 or 5 times a power of ten. */
export function axisTicks(max: number, count = 3): number[] {
    if (!(max > 0)) {
        return [0];
    }

    const rough = max / count;
    const power = 10 ** Math.floor(Math.log10(rough));
    const step =
        [1, 2, 5, 10].map((m) => m * power).find((s) => s >= rough) ??
        10 * power;
    const top = Math.ceil(max / step) * step;

    return Array.from(
        { length: Math.round(top / step) + 1 },
        (_, i) => i * step,
    );
}

/** Which of five steps a value falls in between the lowest and highest: 1 to 5. */
export function heatStep(value: number, low: number, high: number): number {
    if (high <= low) {
        return 3;
    }

    return Math.min(
        5,
        Math.max(1, Math.ceil(((value - low) / (high - low)) * 5)),
    );
}
