import { MetricData } from '../Shared';
export type LiveTradingData = {
readonly day: string | null,
readonly throughHour: number | null,
readonly comparisonDay: string | null,
readonly todaySales: MetricData,
readonly todayOrders: MetricData,
readonly outletsInScope: number,
readonly notReporting: {
id: string,
name: string,
lastReportedDay: string | null,
}[],
readonly lastSyncAt: string | null,
};
export type MixRowData = {
readonly key: string,
readonly label: string,
readonly netSales: number,
readonly sharePct: number,
readonly changePct: number | null,
};
export type MixSegmentRowData = {
readonly key: string,
readonly name: string,
readonly netSales: number,
readonly previousNetSales: number | null,
readonly changePct: number | null,
readonly sharePct: number,
readonly previousSharePct: number | null,
readonly orders: number,
readonly aov: number | null,
readonly grossProfit: number | null,
readonly grossMarginPct: number | null,
readonly top: string | null,
readonly sharePoints: MixSharePointData[],
};
export type MixSharePointData = {
readonly start: string,
readonly end: string,
readonly sharePct: number,
};
export type MixSpreadRowData = {
readonly key: string,
readonly name: string,
readonly netSales: number,
readonly shares: Record<string, number>,
};
export type SalesMetricsSummaryData = {
readonly gross: number,
readonly collected: number,
readonly net: number,
readonly orders: number,
readonly aov: number,
readonly discounts: number,
readonly trends: Record<string, {
previousValue: number | null,
contextKind: string,
}>,
};
