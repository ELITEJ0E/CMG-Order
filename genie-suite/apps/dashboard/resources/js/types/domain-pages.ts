import type { Component } from 'vue';
import type { Better } from '@/lib/change-status';
import type {
    DashboardFilterOptions,
    DashboardFilterState,
    KpiSparkData,
    TrendDelta,
} from '@/types/dashboard';
import type { InventoryOverviewData } from '@/types/generated/Inventory';
import type { DimensionBreakdownData } from '@/types/generated/Shared';

/**
 * A config-driven page: tabs of KPI cards over rows of panels, each panel
 * rendered from one field of the page data. Inventory is the one page still
 * built this way; the IA v0.2 pages that shared it are in resources/js/archive.
 */

export interface DomainPanelDef {
    id: string;
    title: string;
    subtitle?: string;
    tooltip: string;
    source?: string;
    missingMart?: string;
    /** How to render this panel's data. Every panel with a `source` declares one. */
    render?: DomainPanelRender;
}

/** Everything a panel's `render.props` needs to compute its component's props. */
export interface PanelRenderContext {
    panel: DomainPanelDef;
    pageData: DomainPageData;
    filters: DashboardFilterState;
}

/**
 * A panel's rendering: which component, and how to compute its props from
 * page data. `props` returning `null` means "no data this period" — the
 * panel shell falls back to PanelPendingMart.
 */
export interface DomainPanelRender {
    component: Component;
    props: (ctx: PanelRenderContext) => Record<string, unknown> | null;
}

export interface DomainPanelRow {
    columns: 1 | 2 | 3;
    panels: DomainPanelDef[];
}

export interface DomainTabDef {
    id: string;
    label: string;
    rows: DomainPanelRow[];
    /** Optional KPI row for this tab. Any tab may define its own set. */
    kpis?: DomainKpiDef[];
}

export interface DomainKpiDef {
    id: string;
    label: string;
    tooltip: string;
    source?: string;
    missingMart?: string;
    /** Which way is good (lib/change-status.ts); higher when not given. */
    better?: Better;
}

export interface DomainPageConfig {
    title: string;
    tabs: DomainTabDef[];
}

/**
 * A single inventory item row for the stock tables (top stock, out of
 * stock, all stock) — raw qty/value, formatted at the Vue leaf via the
 * inventory config's inventoryStockRows() into the SearchableDataTable-ready
 * Record<string, string> shape. See InventoryMetricsQuery::formatStockRows().
 */
export interface InventoryStockRow {
    item: string;
    category: string;
    qty: number;
    value: number;
    status: string;
    statusTone: string;
}

/**
 * Waste against stock held (Inventory › Health) — wastage value summed
 * across the selected period vs. the latest business_date's total stock
 * value. See InventoryMetricsQuery::waste().
 */
export interface InventoryWasteData {
    wasteValue: number;
    stockValue: number;
    wastePct: number;
}

/**
 * Inventory turnover (Inventory › Overview) — cost of goods used (summed
 * across the period) ÷ average daily stock value in that period. See
 * InventoryMetricsQuery::turnover().
 */
export interface InventoryTurnoverData {
    turnoverRatio: number;
    cogs: number;
    avgStockValue: number;
}

/**
 * Inventory value trend (Inventory › Overview "value-trend" panel) — stock
 * value (ending_value, already ending_quantity * unit_price) per
 * business_date across the selected window, rendered by TrendLineChart.vue.
 * See InventoryMetricsQuery::valueTrend().
 */
export interface InventoryValueTrendData {
    labels: string[];
    value: number[] | Record<string, number>;
}

export interface DomainPageData {
    inventoryOverview?: InventoryOverviewData;
    inventoryByCategory?: DimensionBreakdownData[];
    inventoryValueTrend?: InventoryValueTrendData;
    topStockItems?: InventoryStockRow[];
    outOfStockItems?: InventoryStockRow[];
    allStockItems?: InventoryStockRow[];
    inventoryWaste?: InventoryWasteData;
    inventoryTurnover?: InventoryTurnoverData;
}

/** What a domain page receives from its controller: every data field, plus page chrome. */
export interface DomainPageProps extends DomainPageData {
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    tenantId?: number | null;
    today?: string | null;
}

export interface ResolvedDomainKpi extends KpiSparkData {
    isEmpty: boolean;
    emptyMessage: string;
}

export const EMPTY_TREND: TrendDelta = { direction: 'steady', percentage: '' };
