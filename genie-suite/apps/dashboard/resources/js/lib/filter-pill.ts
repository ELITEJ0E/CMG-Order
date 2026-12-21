import { __ } from '@/i18n';
import { groupOutletsByRegion } from '@/lib/outlet-regions';
import type {
    DashboardFilterOption,
    OutletRegionGroup,
} from '@/types/dashboard';

/**
 * What a dimension pill says (hi-fi v0.1 spec, Filters): "Channels: All";
 * one chosen shows its name, more show "Channels (2)", and on Outlets one
 * whole region shows as "Central (46)".
 */
export type PillLabel =
    | { kind: 'all' }
    | { kind: 'one'; label: string }
    | { kind: 'region'; region: string; count: number }
    | { kind: 'some'; count: number };

/** The chosen ids, or every option's when none is chosen (All). */
export function chosenOrAll(
    chosen: readonly string[],
    options: readonly DashboardFilterOption[],
): string[] {
    return chosen.length === 0 ? options.map((o) => o.id) : [...chosen];
}

/** The ids to apply: none when every option is chosen (All). */
export function toApplied(
    draft: readonly string[],
    options: readonly DashboardFilterOption[],
): string[] {
    return draft.length >= options.length ? [] : [...draft];
}

export function dimensionLabel(
    chosen: readonly string[],
    options: readonly DashboardFilterOption[],
): PillLabel {
    if (chosen.length === 0 || chosen.length >= options.length) {
        return { kind: 'all' };
    }

    if (chosen.length === 1) {
        const option = options.find((o) => o.id === chosen[0]);

        return option
            ? { kind: 'one', label: option.label }
            : { kind: 'some', count: 1 };
    }

    return { kind: 'some', count: chosen.length };
}

export function outletsLabel(
    chosen: readonly string[],
    options: readonly DashboardFilterOption[],
): PillLabel {
    const label = dimensionLabel(chosen, options);

    if (label.kind !== 'some') {
        return label;
    }

    const set = new Set(chosen);
    const region = groupOutletsByRegion([...options]).find(
        (group) =>
            group.outlets.length === set.size &&
            group.outlets.every((outlet) => set.has(outlet.id)),
    );

    return region
        ? { kind: 'region', region: region.region, count: set.size }
        : label;
}

/** The pill's words, with the dimension's translated name: "Channels: All". */
export function pillText(label: PillLabel, name: string): string {
    switch (label.kind) {
        case 'all':
            return __(':name: All', { name });
        case 'one':
            return label.label;
        case 'region':
            return `${label.region} (${label.count})`;
        case 'some':
            return __(':name (:count)', { name, count: String(label.count) });
    }
}

/**
 * The same label without the dimension's name, for a row that names it
 * already (the Filters sheet): "All", "Ipoh", "Central (46)", "3 selected".
 */
export function valueText(label: PillLabel): string {
    switch (label.kind) {
        case 'all':
            return __('All');
        case 'one':
            return label.label;
        case 'region':
            return `${label.region} (${label.count})`;
        case 'some':
            return __(':count selected', { count: String(label.count) });
    }
}

/** A region in the Outlets popover: its outlets, those the search shows, and whether it is open. */
export interface OutletSection extends OutletRegionGroup {
    shown: DashboardFilterOption[];
    open: boolean;
}

/**
 * The Outlets popover's regions (hi-fi v0.1, Outlet filter): collapsed until
 * opened; a search keeps the regions it finds, a region's name showing all
 * its outlets, and opens them.
 */
export function outletSections(
    groups: readonly OutletRegionGroup[],
    query: string,
    expanded: ReadonlySet<string>,
): OutletSection[] {
    const q = query.trim().toLowerCase();

    if (q === '') {
        return groups.map((group) => ({
            ...group,
            shown: group.outlets,
            open: expanded.has(group.region),
        }));
    }

    return groups.flatMap((group) => {
        const shown = group.region.toLowerCase().includes(q)
            ? group.outlets
            : group.outlets.filter((outlet) =>
                  outlet.label.toLowerCase().includes(q),
              );

        return shown.length > 0 ? [{ ...group, shown, open: true }] : [];
    });
}

/** A checkbox over a group: ticked, part ticked or empty. */
export function groupChecked(chosen: number, of: number): boolean | 'mixed' {
    if (chosen === 0) {
        return false;
    }

    return chosen >= of ? true : 'mixed';
}
