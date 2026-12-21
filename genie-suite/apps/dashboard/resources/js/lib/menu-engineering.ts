import type { MenuQuadrant } from '@/types/generated/Menu';

/**
 * The four quadrants, in the prototype's order: `label` names the group on
 * the Menu Engineering toggles, `name` one item's badge.
 */
export const QUADRANTS: { id: MenuQuadrant; label: string; name: string }[] = [
    { id: 'star', label: 'Stars', name: 'Star' },
    { id: 'plowhorse', label: 'Plowhorses', name: 'Plowhorse' },
    { id: 'puzzle', label: 'Puzzles', name: 'Puzzle' },
    { id: 'dog', label: 'Dogs', name: 'Dog' },
];

/** One item's group name, for its badge: "Star". */
export function quadrantName(id: MenuQuadrant): string {
    return QUADRANTS.find((quadrant) => quadrant.id === id)?.name ?? id;
}

/**
 * Where a value sits along an axis centred on its threshold, from 0 to 1:
 * the threshold at the middle, the lowest value at 0 and the highest at 1,
 * each side scaled on its own and arithmetically (HITL 30), so the four
 * quadrants are the same size however lopsided the menu is.
 */
export function splitScale(
    value: number,
    threshold: number,
    low: number,
    high: number,
): number {
    if (value >= threshold) {
        return high > threshold
            ? 0.5 + ((value - threshold) / (high - threshold)) * 0.5
            : 0.5;
    }

    return threshold > low ? ((value - low) / (threshold - low)) * 0.5 : 0.5;
}
