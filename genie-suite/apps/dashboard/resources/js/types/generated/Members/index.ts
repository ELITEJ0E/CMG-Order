export type FunnelStageData = {
readonly key: string,
readonly value: number,
readonly ratePct: number | null,
};
export type MemberNotesData = {
readonly activeSharePct: number | null,
};
export type RecencyBandData = {
readonly key: string,
readonly members: number,
readonly sharePct: number | null,
readonly usualMonthlySpend: number,
readonly changePct: number | null,
readonly trend: number[],
};
export type RetentionRowData = {
readonly key: string,
readonly name: string,
readonly membersYearAgo: number,
readonly stillActive: number,
readonly ratePct: number,
readonly previousRatePct: number | null,
};
