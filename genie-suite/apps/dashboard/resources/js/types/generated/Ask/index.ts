export type AnswerEvidenceData = {
readonly kind: EvidenceKind,
readonly name: string,
readonly value: string | null,
readonly key: string | null,
};
export type AnswerFollowUpData = {
readonly question: string,
readonly options: string[],
};
export type AnswerKind = 'quick' | 'card';
export type AnswerStatus = 'Critical' | 'Monitor' | 'Normal' | 'Favourable';
export type AskAnswerData = {
readonly kind: AnswerKind,
readonly status: AnswerStatus | null,
readonly point: string | null,
readonly text: string | null,
readonly why: string[],
readonly evidence: AnswerEvidenceData[],
readonly followUp: AnswerFollowUpData | null,
};
export type EvidenceKind = 'outlet' | 'item';
export type TradingPhase = 'before_opening' | 'during_trading' | 'after_close';
