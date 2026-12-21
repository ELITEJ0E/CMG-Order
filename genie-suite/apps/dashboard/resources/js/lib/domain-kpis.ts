import { formatCurrency, formatNumber } from '@/lib/format';
import { kpiIconFor, withKpiChrome } from '@/lib/kpi-chrome';
import { kpiEmptyMessage } from '@/lib/kpi-empty-state';
import type { DashboardFilterState } from '@/types/dashboard';
import { EMPTY_TREND } from '@/types/domain-pages';
import type {
    DomainKpiDef,
    DomainPageData,
    DomainPageProps,
    ResolvedDomainKpi,
} from '@/types/domain-pages';

function sparkKpi(
    id: string,
    label: string,
    tooltip: string,
    value: string,
    filters: DashboardFilterState,
): ResolvedDomainKpi {
    const isEmpty = value === '—' || value === '';

    return {
        id,
        label,
        tooltip,
        value,
        trend: EMPTY_TREND,
        sparkline: [],
        isEmpty,
        emptyMessage: kpiEmptyMessage(filters.period),
    };
}

function resolveSource(
    source: string | undefined,
    data: DomainPageData,
): { value: string; isEmpty: boolean } {
    const inventoryOverview = data.inventoryOverview;

    switch (source) {
        case 'inventoryOverview.totalValue':
            return {
                value: inventoryOverview
                    ? formatCurrency(inventoryOverview.totalValue)
                    : '—',
                isEmpty: !inventoryOverview,
            };
        case 'inventoryOverview.stockOnHand':
            return {
                value: inventoryOverview
                    ? formatNumber(inventoryOverview.stockOnHand)
                    : '—',
                isEmpty: !inventoryOverview,
            };
        case 'inventoryOverview.outOfStockCount':
            return {
                value: inventoryOverview
                    ? formatNumber(inventoryOverview.outOfStockCount)
                    : '—',
                isEmpty: !inventoryOverview,
            };
        default:
            return { value: '—', isEmpty: true };
    }
}

export function resolveDomainKpis(
    kpis: DomainKpiDef[],
    data: DomainPageData,
    filters: DashboardFilterState,
): ResolvedDomainKpi[] {
    return kpis.map((kpi) => {
        const resolved = kpi.source
            ? resolveSource(kpi.source, data)
            : { value: '—', isEmpty: true };

        return withKpiChrome(
            {
                ...sparkKpi(
                    kpi.id,
                    kpi.label,
                    kpi.tooltip,
                    resolved.value,
                    filters,
                ),
                icon: kpiIconFor(kpi.id, kpi.label),
                isEmpty: resolved.isEmpty,
                emptyMessage: kpi.missingMart
                    ? 'Data mart not available yet.'
                    : kpiEmptyMessage(filters.period),
            },
            filters,
            { better: kpi.better },
        );
    });
}

/** Props a domain page receives for chrome rather than for panel data. */
const PAGE_CHROME_KEYS = [
    'config',
    'filters',
    'filterOptions',
    'tenantId',
    'today',
] as const;

/**
 * Strip page chrome off the Inertia props, leaving just the data fields, so
 * there is no per-field list to keep in sync with DomainPageData.
 */
export function buildDomainPageData(props: DomainPageProps): DomainPageData {
    const data: Partial<DomainPageProps> & { config?: unknown } = { ...props };

    for (const key of PAGE_CHROME_KEYS) {
        delete data[key];
    }

    return data;
}
