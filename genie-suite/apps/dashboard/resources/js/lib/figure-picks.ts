import type { MetricId } from '@/data/metrics';
import { metricDefinition } from '@/lib/metrics';

/**
 * The figures picked on a detail's trend (hi-fi v0.1 `.m1-ftab`, Outlet and
 * Item Details): several at once, each unit on its own scale. The figures in
 * the first picked unit share the left axis, the next unit takes a right
 * axis and a third unit a hidden scale of its own, as the prototype draws
 * it. A unit past the scales
 * allowed drops the figures of the last one. The last figure stays picked.
 */

/**
 * Each figure tab's colour, by its place in the row: a series colour, not
 * the figure's change. Beely blue, cyan, magenta, amber (hi-fi v1.2's
 * `.m1-ftab` in the slide-ins).
 */
export const FIGURE_COLORS = [
    'var(--series-1)',
    'var(--d1)',
    'var(--d2)',
    'var(--d3)',
] as const;

/** The scale a figure is drawn on: an average apart from the totals. */
export function metricAxis(id: MetricId): string {
    const definition = metricDefinition(id);

    return definition.axis ?? definition.format;
}

export type FigureSides<K> = { left: K[]; right: K[]; third: K[] };

/** The picked figures by unit, in the order each unit was first picked. */
function byUnit<K extends string>(
    picked: readonly K[],
    axisOf: (key: K) => string,
): K[][] {
    const units: string[] = [];

    for (const key of picked) {
        if (!units.includes(axisOf(key))) {
            units.push(axisOf(key));
        }
    }

    return units.map((unit) => picked.filter((key) => axisOf(key) === unit));
}

/**
 * Which picked figures go on the left axis, the right and the outer right,
 * in picked order. A fourth unit has no axis: `togglePick` keeps it out.
 */
export function figureSides<K extends string>(
    picked: readonly K[],
    axisOf: (key: K) => string,
): FigureSides<K> {
    const [left = [], right = [], third = []] = byUnit(picked, axisOf);

    return { left, right, third };
}

/**
 * The picked figures after a tab is pressed: off when on (but never the last
 * one), on when off. A figure in a new unit when every scale (`scales`, two
 * unless given) is taken drops the last scale's figures to take its place.
 */
export function togglePick<K extends string>(
    picked: readonly K[],
    key: K,
    axisOf: (key: K) => string,
    scales = 2,
): K[] {
    if (picked.includes(key)) {
        return picked.length > 1
            ? picked.filter((k) => k !== key)
            : [...picked];
    }

    const units = byUnit(picked, axisOf);
    const known = units.some((keys) => axisOf(keys[0]) === axisOf(key));

    if (known || units.length < scales) {
        return [...picked, key];
    }

    const dropped = units[units.length - 1];

    return [...picked.filter((k) => !dropped.includes(k)), key];
}
