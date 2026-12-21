export type NewOutletRowData = {
readonly key: string,
readonly name: string,
readonly opened: string,
readonly weeksOpen: number,
readonly netSalesPerWeek: number | null,
readonly vsMaturePct: number | null,
readonly changePct: number | null,
readonly weekly: number[],
};
export type NewOutletsSummaryData = {
readonly count: number,
readonly vsMaturePct: number | null,
};
export type OutletDetailData = {
readonly id: string,
readonly name: string,
readonly region: string | null,
readonly trading: boolean,
readonly openedOn: string | null,
readonly lastReportedDay: string | null,
};
export type OutletGroupRowData = {
readonly key: string,
readonly name: string,
readonly outletCount: number,
readonly current: number,
readonly previous: number | null,
readonly changePct: number | null,
};
export type OutletOperationsRowData = {
readonly id: string,
readonly name: string,
readonly region: string | null,
readonly orders: number,
readonly placedOrders: number,
readonly prepTime: number | null,
readonly prepOrders: number,
readonly serveTime: number | null,
readonly serveOrders: number,
readonly deliveryTime: number | null,
readonly deliveryOrders: number,
readonly fulfillmentRate: number | null,
readonly cancellationRate: number | null,
readonly refundRate: number | null,
readonly daysNotReported: number,
};
export type OutletRankEntryData = {
readonly id: string,
readonly name: string,
readonly value: number,
};
export type OutletRankingData = {
readonly count: number,
readonly top: OutletRankEntryData[],
readonly bottom: OutletRankEntryData[],
};
export type OutletSalesRowData = {
readonly id: string,
readonly name: string,
readonly region: string | null,
readonly orders: number,
readonly netSales: number,
readonly grossProfit: number | null,
readonly grossMarginPct: number | null,
readonly changePct: number | null,
};
export type SameStoreGrowthData = {
readonly changePct: number | null,
readonly outletCount: number,
};
