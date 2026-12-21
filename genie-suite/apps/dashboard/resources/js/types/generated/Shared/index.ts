export type Coverage = 'last-sync' | 'watermark';
export type DimensionBreakdownData = {
readonly dimensionKey: string,
readonly label: string,
readonly netSales: number,
readonly orders: number,
readonly sharePct: number,
};
export type MeasureBreakdownRowData = {
readonly key: string,
readonly name: string,
readonly value: number,
readonly previous: number | null,
readonly changePct: number | null,
readonly sharePct: number | null,
readonly marginPct: number | null,
readonly priceEffect: number | null,
readonly mixEffect: number | null,
};
export type MetricData = {
readonly value: number | null,
readonly previous: number | null,
readonly series: number[],
readonly previousSeries: (number| null)[],
readonly context: string | null,
readonly interval: TrendInterval,
};
export type TrendInterval = 'hour' | 'day' | 'week' | 'month' | 'year';
