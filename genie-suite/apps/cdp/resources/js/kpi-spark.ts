/**
 * A KPI card's spark line as SVG points (the Dashboard's `lib/kpi-spark-area.ts`, hi-fi v0.1 `.bz-sl`): the line in
 * the upper part of a 240 × 52 box and an area under it to the foot.
 */
export type SparkArea = { line: string; area: string };

export const SPARK_WIDTH = 240;
export const SPARK_HEIGHT = 52;
/** Room above the highest value and below the lowest, before the foot. */
const TOP = 10;
const BOTTOM = 10;

const round = (value: number): number => Math.round(value * 10) / 10;

/** The spark line, or null with fewer than two values. */
export function sparkArea(series: readonly (number | null)[]): SparkArea | null {
    const points = series.flatMap((value, index): [number, number][] => (value === null || !Number.isFinite(value) ? [] : [[index, value]]));

    if (points.length < 2) {
        return null;
    }

    const last = series.length - 1;
    const values = points.map(([, value]) => value);
    const low = Math.min(...values);
    const high = Math.max(...values);
    const span = SPARK_HEIGHT - TOP - BOTTOM;
    const xOf = (at: number): number => round((at / Math.max(last, 1)) * SPARK_WIDTH);
    // A flat series sits in the middle of the band.
    const yOf = (value: number): number => round(high === low ? TOP + span / 2 : TOP + ((high - value) / (high - low)) * span);
    const xy = points.map(([at, value]) => `${xOf(at)},${yOf(value)}`);

    return {
        line: xy.join(' '),
        area: [`${xOf(points[0][0])},${SPARK_HEIGHT}`, ...xy, `${xOf(points.at(-1)![0])},${SPARK_HEIGHT}`].join(' '),
    };
}
