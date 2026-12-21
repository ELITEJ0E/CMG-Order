export type LiabilityRowData = {
readonly key: string,
readonly name: string,
readonly value: number,
readonly sharePct: number,
readonly points: number,
readonly previousValue: number | null,
};
export type MonthPointData = {
readonly month: string,
readonly value: number,
};
export type RewardCostRowData = {
readonly key: string,
readonly name: string,
readonly pointsRedeemed: number,
readonly rewardValue: number,
readonly memberNetSales: number,
readonly costPct: number | null,
readonly previousCostPct: number | null,
};
export type RewardNotesData = {
readonly pointsOutstanding: number | null,
};
export type SalesShareRowData = {
readonly key: string,
readonly name: string,
readonly memberNetSales: number,
readonly sharePct: number,
readonly ratePct: number | null,
readonly previousRatePct: number | null,
};
export type TierRowData = {
readonly key: string,
readonly name: string,
readonly members: number,
readonly baseSharePct: number,
readonly salesSharePct: number | null,
readonly rewardCost: number,
readonly rewardCostPct: number | null,
};
export type UpliftRowData = {
readonly key: string,
readonly name: string,
readonly memberOrderValue: number,
readonly nonMemberOrderValue: number | null,
readonly upliftPct: number | null,
readonly previousUpliftPct: number | null,
readonly memberNetSales: number,
};
