import { describe, expect, it } from 'vitest';
import { buildDomainPageData, resolveDomainKpis } from '@/lib/domain-kpis';
import { formatCurrency, formatNumber } from '@/lib/format';
import type { DashboardFilterState } from '@/types/dashboard';
import type {
    DomainKpiDef,
    DomainPageData,
    DomainPageProps,
} from '@/types/domain-pages';

const monthlyFilters: DashboardFilterState = {
    outlets: ['all-outlets'],
    channels: ['all-channels'],
    orderTypes: ['all-order-types'],
    period: 'monthly',
    startDate: '2026-05-01',
    endDate: '2026-05-15',
    compareStartDate: '2026-04-01',
    compareEndDate: '2026-04-30',
    compare: 'previous',
    align: 'weekday',
};

const pageData: DomainPageData = {
    inventoryOverview: {
        totalValue: 12_345.6,
        stockOnHand: 870,
        outOfStockCount: 3,
    },
};

const kpis: DomainKpiDef[] = [
    {
        id: 'total-value',
        label: 'Total inventory value',
        tooltip: 'Total stock on hand value.',
        source: 'inventoryOverview.totalValue',
    },
    {
        id: 'stock-on-hand',
        label: 'Stock on hand',
        tooltip: 'Units on hand.',
        source: 'inventoryOverview.stockOnHand',
    },
    {
        id: 'out-of-stock',
        label: 'Items out of stock',
        tooltip: 'Items with zero stock.',
        source: 'inventoryOverview.outOfStockCount',
    },
    {
        id: 'low-stock',
        label: 'Low stock items',
        tooltip: 'Items below reorder threshold.',
        missingMart: 'mart_low_stock_alerts',
    },
];

describe('resolveDomainKpis', () => {
    it('formats inventory overview values', () => {
        const [totalValue, stockOnHand, outOfStock] = resolveDomainKpis(
            kpis,
            pageData,
            monthlyFilters,
        );

        expect(totalValue.value).toBe(formatCurrency(12_345.6));
        expect(totalValue.isEmpty).toBe(false);
        expect(totalValue.icon).toBeDefined();
        expect(stockOnHand.value).toBe(formatNumber(870));
        expect(outOfStock.value).toBe(formatNumber(3));
    });

    it('marks inventory KPIs empty when the overview is missing', () => {
        const [totalValue] = resolveDomainKpis(kpis, {}, monthlyFilters);

        expect(totalValue.value).toBe('—');
        expect(totalValue.isEmpty).toBe(true);
        expect(totalValue.emptyMessage).toBe(
            'No transactions recorded this month.',
        );
    });

    it('explains a KPI whose mart does not exist yet', () => {
        const lowStock = resolveDomainKpis(kpis, pageData, monthlyFilters)[3];

        expect(lowStock.isEmpty).toBe(true);
        expect(lowStock.emptyMessage).toBe('Data mart not available yet.');
    });
});

describe('buildDomainPageData', () => {
    it('keeps the data fields and drops page chrome', () => {
        const props = {
            ...pageData,
            config: { title: 'Inventory', tabs: [] },
            filters: monthlyFilters,
            filterOptions: {},
            tenantId: 3,
        } as unknown as DomainPageProps;

        expect(buildDomainPageData(props)).toEqual(pageData);
    });
});
