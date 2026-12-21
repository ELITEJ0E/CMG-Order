import { __ } from '@/i18n';
import { formatNumber } from '@/lib/format';
import type {
    OutletOperationsRowData,
    OutletSalesRowData,
} from '@/types/generated/Outlets';

/** The region an outlet with none is listed under (`OutletDirectory`). */
export const NO_REGION = 'Unassigned';

/**
 * One outlet in All Outlets (hi-fi v1.2): its name and region, with its
 * sales and its operations for the period, either missing when the outlet
 * has none of that kind.
 */
export interface OutletRow {
    id: string;
    name: string;
    region: string;
    sales: OutletSalesRowData | null;
    operations: OutletOperationsRowData | null;
}

/** Every outlet in either list, one row each, most net sales first. */
export function outletRows(
    sales: readonly OutletSalesRowData[],
    operations: readonly OutletOperationsRowData[],
): OutletRow[] {
    const rows = new Map<string, OutletRow>();

    for (const row of sales) {
        rows.set(row.id, {
            id: row.id,
            name: row.name,
            region: row.region ?? NO_REGION,
            sales: row,
            operations: null,
        });
    }

    for (const row of operations) {
        const known = rows.get(row.id);

        rows.set(
            row.id,
            known
                ? { ...known, operations: row }
                : {
                      id: row.id,
                      name: row.name,
                      region: row.region ?? NO_REGION,
                      sales: null,
                      operations: row,
                  },
        );
    }

    return [...rows.values()].sort(
        (a, b) => (b.sales?.netSales ?? -1) - (a.sales?.netSales ?? -1),
    );
}

/**
 * The rows a search and a region filter leave: the search reads names and
 * outlet ids (the prototype's `find`), and no regions chosen is every one.
 */
export function filterOutlets(
    rows: readonly OutletRow[],
    search: string,
    regions: readonly string[],
): OutletRow[] {
    const words = search.trim().toLowerCase();

    return rows.filter(
        (row) =>
            (regions.length === 0 || regions.includes(row.region)) &&
            (words === '' ||
                row.name.toLowerCase().includes(words) ||
                row.id.toLowerCase().includes(words)),
    );
}

/** Each region with its outlets, the most outlets first. */
export function regionOptions(
    rows: readonly OutletRow[],
): { value: string; count: number }[] {
    const counts = new Map<string, number>();

    for (const row of rows) {
        counts.set(row.region, (counts.get(row.region) ?? 0) + 1);
    }

    return [...counts]
        .map(([value, count]) => ({ value, count }))
        .sort((a, b) => b.count - a.count || a.value.localeCompare(b.value));
}

/** The card's count: "Showing 20 of 76 outlets", or all of them. */
export function outletsCount(shown: number, total: number): string {
    if (total === 0) {
        return __('No outlets');
    }

    if (total === 1) {
        return __('Showing 1 outlet');
    }

    return shown < total
        ? __('Showing :shown of :total outlets', {
              shown: formatNumber(shown),
              total: formatNumber(total),
          })
        : __('Showing all :total outlets', { total: formatNumber(total) });
}
