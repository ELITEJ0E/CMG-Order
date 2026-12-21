import type {
    DashboardFilterOption,
    OutletRegionGroup,
} from '@/types/dashboard';

export function getOutletRegion(
    outlet: Pick<DashboardFilterOption, 'id' | 'label' | 'region'>,
): string {
    const region = outlet.region?.trim();

    return region && region.length > 0 ? region : 'Other';
}

export function groupOutletsByRegion(
    outlets: DashboardFilterOption[],
): OutletRegionGroup[] {
    const groups = new Map<string, DashboardFilterOption[]>();

    for (const outlet of outlets) {
        if (outlet.id === 'all-outlets') {
            continue;
        }

        const region = getOutletRegion(outlet);
        const existing = groups.get(region) ?? [];
        existing.push(outlet);
        groups.set(region, existing);
    }

    return [...groups.entries()]
        .sort(([a], [b]) => {
            if (a === 'Other') {
                return 1;
            }

            if (b === 'Other') {
                return -1;
            }

            return a.localeCompare(b);
        })
        .map(([region, regionOutlets]) => ({
            region,
            outlets: regionOutlets.sort((a, b) =>
                a.label.localeCompare(b.label),
            ),
        }));
}
