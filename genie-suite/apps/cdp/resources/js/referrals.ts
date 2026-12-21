import { __, formatMoney, formatNumber } from '@/i18n';
import type { LoyaltyRelated, ReferralRewardRule, ReferralRowData, ReferralRulesData, ReferralState } from '@/types/cdp';

// Referrals (D5) in words: the rules' rewards and checks, and where a referral is. Call these during render, like __().

export const REFERRAL_CHECKS = ['phone', 'device'] as const;

export type ReferralCheckCode = (typeof REFERRAL_CHECKS)[number];

/** A check against referring oneself (CDP hi-fi v1.0 `referral-rules.html`'s Block Duplicates). */
export function referralCheckLabel(check: string): string {
    return ({ phone: __('Same mobile number'), device: __('Same device') } as Record<string, string>)[check] ?? check;
}

/** What one side gets, as v1.1's `REF.rewardText`: the Voucher's name, e.g. "Free Drink", or "200 points"; "No Reward" for none. */
export function referralRewardText(reward: ReferralRewardRule | null, voucherNames: Record<string, string>, pointsName: { one: string; many: string }): string {
    if (reward === null) {
        return __('No Reward');
    }

    if (reward.kind === 'points') {
        const points = reward.points ?? 0;

        return `${formatNumber(points)} ${points === 1 ? pointsName.one : pointsName.many}`;
    }

    const name = reward.voucher_id === null ? null : (voucherNames[String(reward.voucher_id)] ?? null);

    return name ?? __('A Voucher no longer there');
}

/** Why a points reward is not credited while the loyalty programme is off, and what happens to it. */
export function pointsWhileLoyaltyOffText(pointsName: { one: string; many: string }, days: number): string {
    return __('Loyalty is off, so :points are not credited. They are tried again each day for :days after the friend qualifies, then not given.', {
        points: pointsName.many,
        days: withinDaysText(days),
    });
}

/** A minimum first order: "RM 20.00", or "No minimum". */
export function minOrderText(sen: number): string {
    return sen === 0 ? __('No minimum') : formatMoney(sen, 'MYR');
}

/** Days from joining to place it in: "30 days", or "Unlimited". */
export function withinDaysText(days: number | null): string {
    return days === null ? __('Unlimited') : days === 1 ? __('1 day') : __(':count days', { count: formatNumber(days) });
}

/** The three tabs All Referrals and the member page's chips sort a referral into. */
export type ReferralTab = 'rewarded' | 'progress' | 'closed';

export function referralTab(state: ReferralState): ReferralTab {
    return state === 'rewarded' ? 'rewarded' : state === 'waiting' ? 'progress' : 'closed';
}

export function referralTabLabel(tab: ReferralTab): string {
    return { rewarded: __('Both rewarded'), progress: __('In progress'), closed: __('Blocked or expired') }[tab];
}

export function referralChipClass(state: ReferralState): string {
    return { rewarded: 'status-chip--good', progress: 'status-chip--warn', closed: 'status-chip--bad' }[referralTab(state)];
}

/** The chip's detail: where the referral is, and why. */
export function referralStateDetail(row: Pick<ReferralRowData, 'state' | 'blockedReason' | 'minOrder' | 'expiresOn' | 'joinedOn' | 'referrerReward'>): string {
    switch (row.state) {
        case 'waiting':
            return row.minOrder === 0 ? __('Waiting for first order') : __('Waiting for a first order of :amount', { amount: formatMoney(row.minOrder, 'MYR') });
        case 'expired':
            return __('Expired: no qualifying order in time');
        case 'blocked':
            return row.blockedReason === 'same_phone' ? __('Blocked: same mobile number') : __('Blocked: same device');
        case 'taken_back':
            return __('Rewards taken back: order voided or refunded');
        case 'rewarded':
            return row.referrerReward.outcome === 'capped' ? __('Rewarded; the referrer had reached the yearly limit') : __('Both rewarded');
    }
}

/** One side's reward as it went: given, not given (and why), capped, or none. */
export function rewardOutcomeText(outcome: ReferralRowData['referrerReward']['outcome']): string {
    if (outcome === null) {
        return __('Not given yet');
    }

    return { given: __('Given'), capped: __('Yearly limit reached'), not_given: __('Not given'), none: __('No reward') }[outcome];
}

/** Who can refer: "Any Mobile App member", "Gold members and up", or "Platinum members only" for the top tier. */
export function whoCanReferText(minTier: string | null, tiers: { code: string; name: string }[]): string {
    const index = minTier === null ? 0 : tiers.findIndex((tier) => tier.code === minTier);

    if (index < 0) {
        return __('A tier no longer in the programme: no one can refer');
    }

    if (index === 0) {
        return __('Any Mobile App member');
    }

    return index === tiers.length - 1 ? __(':tier members only', { tier: tiers[index].name }) : __(':tier members and up', { tier: tiers[index].name });
}

/** The first order that qualifies: "A first order of RM 20.00 or more, within 30 days of joining". */
export function qualifyingOrderText(minOrder: number, withinDays: number | null): string {
    const order = minOrder === 0 ? __('A first order of any amount') : __('A first order of :amount or more', { amount: formatMoney(minOrder, 'MYR') });

    return withinDays === null ? __(':order, with no time limit', { order }) : __(':order, within :days of joining', { order, days: withinDaysText(withinDays) });
}

/** One line of What Members See: its words, with the part in bold given apart. */
export type SeenLine = { text: string } | { before: string; bold: string; after: string };

export interface ReferralSeeInput {
    rules: Pick<ReferralRulesData, 'enabled' | 'min_tier' | 'min_order' | 'within_days' | 'referrer_reward' | 'member_reward' | 'yearly_cap' | 'checks'>;
    tiers: { code: string; name: string }[];
    voucherNames: Record<string, string>;
    pointsName: { one: string; many: string };
}

/** What Members See (CDP hi-fi v1.0 `referral-rules.html`): the programme as Members read it in the app. */
export function referralSeenLines({ rules, tiers, voucherNames, pointsName }: ReferralSeeInput): SeenLine[] {
    if (!rules.enabled) {
        return [{ text: __('The referral programme is turned off. Members cannot send invites in the Mobile App.') }];
    }

    const lines: SeenLine[] = [];
    const who = rules.min_tier === null ? null : whoCanReferText(rules.min_tier, tiers);
    lines.push({ text: who === null ? __('Share your code from Refer a Friend in the Mobile App.') : __('Share your code from Refer a Friend in the Mobile App (open to :who).', { who }) });

    const order = rules.min_order === 0 ? __('a first order') : __('a first order of :amount or more', { amount: formatMoney(rules.min_order, 'MYR') });
    lines.push({ text: rules.within_days === null ? __('Your friend joins and places :order.', { order }) : __('Your friend joins and places :order within :days.', { order, days: withinDaysText(rules.within_days) }) });

    if (rules.referrer_reward !== null) {
        lines.push({ before: __('You get '), bold: referralRewardText(rules.referrer_reward, voucherNames, pointsName), after: '.' });
    }

    if (rules.member_reward !== null) {
        lines.push({ before: __('Your friend gets '), bold: referralRewardText(rules.member_reward, voucherNames, pointsName), after: '.' });
    }

    lines.push({ text: rules.yearly_cap === 1 ? __('Up to 1 rewarded referral a year.') : __('Up to :count rewarded referrals a year.', { count: formatNumber(rules.yearly_cap) }) });

    if (rules.checks.length > 0) {
        const checked = rules.checks.map((check) => ({ phone: __('the mobile number'), device: __('the device') })[check as ReferralCheckCode] ?? check).join(__(' and '));
        lines.push({ text: __('We check :checks of each new member, so no one can refer themselves.', { checks: checked }) });
    }

    lines.push({ text: __('Accepting an invite is not marketing consent.') });

    return lines;
}

/**
 * Loyalty Rules' What Members See lines for the referral programme (v1.1 `loyalty-settings.html`), while it is on: what
 * each side gets, and the checks as saved (W11 deviation: v1.1 always names the mobile number).
 */
export function referralSeeLines(referrals: LoyaltyRelated['referrals'], voucherNames: Record<string, string>, pointsName: { one: string; many: string }): string[] {
    if (!referrals.enabled) {
        return [];
    }

    const lines = [
        __('Refer a friend: you get :referrer when they place their first order; they get :member.', {
            referrer: referralRewardText(referrals.referrerReward, voucherNames, pointsName),
            member: referralRewardText(referrals.memberReward, voucherNames, pointsName),
        }),
    ];
    const checks = referrals.checks.map((check) => ({ phone: __('the mobile number'), device: __('the device') })[check as ReferralCheckCode] ?? check).join(__(' and '));

    lines.push(checks === '' ? __('Accepting an invite is not marketing consent.') : __('We check :checks of each new member; accepting an invite is not marketing consent.', { checks }));

    return lines;
}
