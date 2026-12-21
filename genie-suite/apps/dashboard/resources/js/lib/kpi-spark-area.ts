/**
 * A KPI card's spark line as SVG points (hi-fi v0.1 `.bz-sl`): the line in
 * the upper part of a 240 × 52 box and an area under it to the foot. A day
 * still trading is drawn like the rest (hi-fi v1.2).
 */
export interface SparkArea {
    line: string;
    /** The line closed down to the foot of the box, for the fill. */
    area: string;
}

export const SPARK_WIDTH = 240;
export const SPARK_HEIGHT = 52;
/** Room above the highest value and below the lowest, before the foot. */
const TOP = 10;
const BOTTOM = 10;

type Series = readonly (number | null)[] | Record<string, number>;

/** Each value with its place along the period: an index or a day of month. */
function positioned(series: Series): [number, number][] {
    if (Array.isArray(series)) {
        return series.flatMap((value, index) =>
            value === null || !Number.isFinite(value) ? [] : [[index, value]],
        );
    }

    return Object.entries(series)
        .map(([key, value]) => [Number(key), value] as [number, number])
        .filter(([at, value]) => Number.isFinite(at) && Number.isFinite(value))
        .sort(([a], [b]) => a - b);
}

const round = (value: number) => Math.round(value * 10) / 10;

/**
 * The spark line, or null with fewer than two values. `xDomain` (say
 * `[1, 31]` for a month) leaves room for the days still to come.
 */
export function sparkArea(
    series: Series,
    xDomain?: [number, number],
): SparkArea | null {
    const points = positioned(series);

    if (points.length < 2) {
        return null;
    }

    const [first, last] =
        xDomain ??
        (Array.isArray(series)
            ? [0, series.length - 1]
            : [points[0][0], points.at(-1)![0]]);
    const values = points.map(([, value]) => value);
    const low = Math.min(...values);
    const high = Math.max(...values);
    const span = SPARK_HEIGHT - TOP - BOTTOM;
    const xOf = (at: number) =>
        round(((at - first) / Math.max(last - first, 1)) * SPARK_WIDTH);
    // A flat series sits in the middle of the band.
    const yOf = (value: number) =>
        round(
            high === low
                ? TOP + span / 2
                : TOP + ((high - value) / (high - low)) * span,
        );
    const xy = points.map(([at, value]) => `${xOf(at)},${yOf(value)}`);
    const foot = SPARK_HEIGHT;

    return {
        line: xy.join(' '),
        area: [
            `${xOf(points[0][0])},${foot}`,
            ...xy,
            `${xOf(points.at(-1)![0])},${foot}`,
        ].join(' '),
    };
}
