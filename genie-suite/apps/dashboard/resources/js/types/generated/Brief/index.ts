export type BriefItemStatus = 'Critical' | 'Monitor' | 'Favorable';
export type DailyBriefData = {
readonly id: number,
readonly headline: string,
readonly closingDate: string,
readonly writtenAt: string,
readonly items: DailyBriefItemData[],
};
export type DailyBriefDemoData = {
readonly writing: boolean,
readonly error: string | null,
readonly closingDate: string,
readonly earlier: DailyBriefData[],
};
export type DailyBriefItemData = {
readonly id: number,
readonly text: string,
readonly status: BriefItemStatus,
};
