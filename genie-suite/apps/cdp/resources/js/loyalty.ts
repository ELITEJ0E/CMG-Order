import { __, formatMoney, formatNumber } from '@/i18n';
import { rememberedLink } from '@/periodScope';
import { referralRewardText } from '@/referrals';
import { salesChannelLabel } from '@/segments';
import type { LoyaltyChannel, LoyaltyRelated, LoyaltySettings, LoyaltyTier, PointKind, ProgrammeSetting, TierMoveDown, TierPeriod, TierReview } from '@/types/cdp';

// Labels for the loyalty codes the server sends. Call these during render, like __().

export function pointKindLabel(kind: PointKind): string {
    return {
        earn: __('Earned'),
        redeem: __('Spent as cash'),
        order_change: __('Order changed'),
        expire: __('Expired'),
        adjust: __('Adjusted by staff'),
        profile: __('Completed profile'),
        given_back: __('Given back'),
        opening: __('Opening balance, imported'),
        referral: __('Referral'),
    }[kind];
}

export function programmeSettingLabel(setting: ProgrammeSetting): string {
    return {
        enabled: __('On or off'),
        points_per_ringgit: __('Points for each RM1 spent'),
        earn_on: __('Earning points on spend'),
        earn_channels: __('Where members earn'),
        tiers: __('Tiers'),
        tier_period: __('Period counted'),
        tier_review: __('How often tiers are reviewed'),
        tier_move_down: __('How members move down'),
        points_name_one: __('Name for one point'),
        points_name_many: __('Name for many points'),
        expiry_months: __('Points expiry'),
        redemption_points: __('Points for each unit off'),
        redemption_unit: __('What a unit is worth'),
        minimum_units: __('Fewest units at a time'),
        points_to_cash: __('Spending points as money off'),
        spend_max_share: __('Most of an order points can pay'),
        spend_channels: __('Where members spend points as cash'),
        points_to_voucher: __('Claiming vouchers with points'),
    }[setting];
}

/** Where Members earn and spend points (HITL 37), as the hi-fi names the order channels. */
export function channelLabel(channel: LoyaltyChannel): string {
    return { pos: __('POS'), mini_program: __('Mini Program'), app: __('Mobile App') }[channel];
}

/**
 * An order's channel on Loyalty's pages (CDP v1.1 gaps W10): the programme's own channels as Loyalty Rules names them
 * (the prototype's `PRODUCTS.channelLabel`: Mini Program, Mobile App), any other as Orders does.
 */
export function orderChannelLabel(channel: string): string {
    return channel === 'pos' || channel === 'mini_program' || channel === 'app' ? channelLabel(channel) : salesChannelLabel(channel);
}

/** "POS, Mini Program". */
export function channelsText(channels: LoyaltyChannel[]): string {
    return channels.map(channelLabel).join(', ');
}

/**
 * The channels the Tenant has: the Mobile App's only with the Mobile App. A channel the Tenant no longer has stays
 * saved, so it comes back with the product, but no one is told of it.
 */
export function offeredChannels<T extends LoyaltyChannel>(channels: T[], mobileApp: boolean): T[] {
    return channels.filter((channel) => mobileApp || channel !== 'app');
}

/**
 * The programme's rules in the units a person reads them (ringgit as sen, multipliers as times), from the saved
 * settings or from what the edit form holds so far.
 */
export type ProgrammeRules = {
    enabled: boolean;
    /** Members earn on spend (HITL 37). */
    earnOn: boolean;
    /** Points for each RM1 spent, before the tier's multiplier. */
    rate: number;
    /** Where Members earn, of the channels the Tenant has. */
    earnChannels: LoyaltyChannel[];
    /** Each tier's threshold in qualifying points (HITL 35), and its rewards' Vouchers by name and its perk (HITL 40). */
    tiers: ({ name: string; fromPoints: number; multiplier: number } & TierExtras)[];
    tierPeriod: TierPeriod;
    tierReview: TierReview;
    tierMoveDown: TierMoveDown;
    /** What Members call one point and many (HITL 36). */
    pointsName: PointsName;
    expiryMonths: number | null;
    pointsToCash: boolean;
    redemptionPoints: number;
    redemptionUnitSen: number;
    minimumUnits: number;
    /** The most of an order points may pay, in percent. */
    spendMaxShare: number;
    /** Where Members spend points as money off, of the channels the Tenant has. */
    spendChannels: LoyaltyChannel[];
    /** Members claim vouchers with points in the Mobile App: never without it. */
    pointsToVoucher: boolean;
};

/**
 * A tier's rewards, as the names of their Vouchers, and its perk (HITL 40). The rewards are null without the Mobile App,
 * whose Wallet they go in.
 */
export type TierExtras = { up: string | null; birthday: string | null; monthly: string | null; perk: string | null };

/** A Voucher's name, from the names the page was given, or its ID when it has none there. */
export function voucherName(id: number | null, names: Record<string, string>): string | null {
    return id === null ? null : (names[String(id)] ?? __('Voucher :id', { id }));
}

/** A tier's rewards and perk as Members meet them: the Vouchers only with the Mobile App. */
export function tierExtras(tier: Pick<LoyaltyTier, 'reward_up' | 'reward_birthday' | 'reward_monthly' | 'perk'>, names: Record<string, string>, mobileApp: boolean): TierExtras {
    return {
        up: mobileApp ? voucherName(tier.reward_up, names) : null,
        birthday: mobileApp ? voucherName(tier.reward_birthday, names) : null,
        monthly: mobileApp ? voucherName(tier.reward_monthly, names) : null,
        perk: tier.perk?.trim() || null,
    };
}

/** A tier's rewards and perk in a few words (CDP hi-fi `tierSum`): the Vouchers' names and the perk, or "None". */
export function tierSummary(extras: TierExtras): string {
    return [extras.up, extras.birthday, extras.monthly, extras.perk].filter(Boolean).join(', ') || __('None');
}

/** What Members call points (HITL 36): `one` for 1, `many` for any other number. */
export type PointsName = { one: string; many: string };

/**
 * The rules as Members meet them: `mobileApp` says whether the Tenant has the Mobile App; `voucherNames` names the
 * tiers' rewards.
 */
export function rulesOf(settings: LoyaltySettings, mobileApp: boolean, voucherNames: Record<string, string> = {}): ProgrammeRules {
    return {
        enabled: settings.enabled,
        earnOn: settings.earn_on,
        rate: Number(settings.points_per_ringgit),
        earnChannels: offeredChannels(settings.earn_channels, mobileApp),
        tiers: settings.tiers.map((tier) => ({ name: tier.name, fromPoints: tier.from_points, multiplier: tier.multiplier_bp / 10000, ...tierExtras(tier, voucherNames, mobileApp) })),
        tierPeriod: settings.tier_period,
        tierReview: settings.tier_review,
        tierMoveDown: settings.tier_move_down,
        pointsName: { one: settings.points_name_one, many: settings.points_name_many },
        expiryMonths: settings.expiry_months,
        pointsToCash: settings.points_to_cash,
        redemptionPoints: settings.redemption_points,
        redemptionUnitSen: settings.redemption_unit,
        minimumUnits: settings.minimum_units,
        spendMaxShare: settings.spend_max_share,
        spendChannels: offeredChannels(settings.spend_channels, mobileApp),
        pointsToVoucher: mobileApp && settings.points_to_voucher,
    };
}

/** A count of points to two places at most: 1, 1.25. */
export function pointsAmount(points: number): string {
    return formatNumber(Math.round(points * 100) / 100);
}

/** "1 point", "1.25 points". */
export function pointsText(points: number): string {
    return points === 1 ? __('1 point') : __(':points points', { points: pointsAmount(points) });
}

/** "1 point for each RM1 spent", at a tier's multiplier. */
export function earnRateText(rules: ProgrammeRules, multiplier = 1): string {
    return __(':points for each RM1 spent', { points: pointsText(rules.rate * multiplier) });
}

/** "1 point for each RM1 spent at POS, Mini Program" (CDP hi-fi `loyalty-settings.html`, Earn points on spend). */
export function earnWhereText(rules: ProgrammeRules): string {
    return __(':rate at :where', { rate: earnRateText(rules), where: channelsText(rules.earnChannels) });
}

/** "100 points for each RM 1.00 off, at least 5 units at a time, up to 50% of an order at Mini Program, Mobile App". */
export function spendRateText(rules: ProgrammeRules): string {
    return __(':points for each :amount off, at least :units at a time, up to :share% of an order at :where', {
        points: pointsText(rules.redemptionPoints),
        amount: formatMoney(rules.redemptionUnitSen, 'MYR'),
        units: rules.minimumUnits === 1 ? __('1 unit') : __(':units units', { units: formatNumber(rules.minimumUnits) }),
        share: formatNumber(rules.spendMaxShare),
        where: channelsText(rules.spendChannels),
    });
}

/** "12 months after the order", "Never". */
export function expiryText(months: number | null): string {
    return months === null ? __('Never') : __(':months months after the order', { months: formatNumber(months) });
}

/** The period tiers are counted over (HITL 35): "12 months, rolling", "Calendar year". */
export function tierPeriodLabel(period: TierPeriod): string {
    return { rolling_12: __('12 months, rolling'), calendar_year: __('Calendar year') }[period];
}

/** How often tiers are reviewed: "Every month". */
export function tierReviewLabel(review: TierReview): string {
    return { monthly: __('Every month'), quarterly: __('Every quarter'), yearly: __('Every year') }[review];
}

/** How a Member moves down at a review: "One tier at a time". */
export function tierMoveDownLabel(moveDown: TierMoveDown): string {
    return { one_tier: __('One tier at a time'), qualified: __('To the tier they qualify for') }[moveDown];
}

/** How tiers are counted (CDP hi-fi `loyalty-settings.html`): "12 months, rolling; reviewed every quarter; move down one tier at a time". */
export function tierCountingText(rules: ProgrammeRules): string {
    return __(':period; reviewed :review; move down :moveDown', {
        period: tierPeriodLabel(rules.tierPeriod),
        review: { monthly: __('every month'), quarterly: __('every quarter'), yearly: __('every year') }[rules.tierReview],
        moveDown: { one_tier: __('one tier at a time'), qualified: __('to the tier they qualify for') }[rules.tierMoveDown],
    });
}

/** "500 qualifying points a year", the threshold the way the hi-fi words it on the rules and the tier's page. */
export function qualifyingPointsText(points: number): string {
    return __(':points qualifying points a year', { points: formatNumber(points) });
}

/** "1 bean", "1.25 beans": a number of points in the name Members know them by (HITL 36). */
export function namedPoints(points: number, name: PointsName): string {
    return __(':points :name', { points: pointsAmount(points), name: points === 1 ? name.one : name.many });
}

/**
 * What a Member on the tier reads about the programme (CDP hi-fi `loyalty-settings.html`, What Members See), made from
 * the rules, never written by hand, and in the name the Tenant gives points (HITL 36). The first line's points are
 * bold: `earn` holds them, and the line's text has `:points` where they go.
 */
export function membersSee(rules: ProgrammeRules, index: number): { earn: string | null; lines: string[] } {
    const many = rules.pointsName.many;

    if (!rules.enabled) {
        return { earn: null, lines: [__('Loyalty is off: no :name are earned or spent, and tiers stay as they are. :Name held are kept.', { name: many })] };
    }

    const tier = rules.tiers[index];
    const next = rules.tiers[index + 1];
    const earns = rules.earnOn && rules.earnChannels.length > 0;
    const lines = [earns ? __('You earn :points for each RM1 you spend.') : __('You do not earn :name on what you spend now.', { name: many })];

    if (tier) {
        lines.push(
            index === 0
                ? __('Everyone starts at :tier.', { tier: tier.name })
                : __('Keep :tier by earning :points qualifying :name in :period.', {
                      tier: tier.name,
                      points: formatNumber(tier.fromPoints),
                      name: many,
                      period: rules.tierPeriod === 'calendar_year' ? __('a calendar year') : __('12 months'),
                  }),
        );
    }

    if (next) {
        lines.push(__('Reach :tier at :points qualifying :name.', { tier: next.name, points: formatNumber(next.fromPoints), name: many }));
    }

    // The tier's rewards and perk (HITL 40), as the hi-fi words them.
    if (tier?.up) {
        lines.push(__('On reaching :tier: :voucher.', { tier: tier.name, voucher: tier.up }));
    }

    if (tier?.birthday) {
        lines.push(__('In your birthday month: :voucher.', { voucher: tier.birthday }));
    }

    if (tier?.monthly) {
        lines.push(__('Every month on the 1st: :voucher.', { voucher: tier.monthly }));
    }

    if (tier?.perk) {
        lines.push(/[.!?]$/.test(tier.perk) ? tier.perk : `${tier.perk}.`);
    }

    // Where, in one line (v1.1 `loyalty-settings.html` `see`: "Collect points at …. Spend them as cash off at …, or on
    // vouchers in the Mobile App."), in the channels the Tenant has (HITL 37); the vouchers only while Members can claim
    // them with points. v1.1 has no expiry line, so neither has this.
    const spends = rules.pointsToCash && rules.spendChannels.length > 0;
    const where = { name: many, where: channelsText(rules.spendChannels) };
    // After "Collect … at …." the points are "them"; with nothing earned now, they are the Member's own.
    const spending = earns
        ? spends
            ? rules.pointsToVoucher
                ? __('Spend them as cash off at :where, or on vouchers in the Mobile App.', where)
                : __('Spend them as cash off at :where.', where)
            : rules.pointsToVoucher
              ? __('Spend them on vouchers in the Mobile App.')
              : __('They cannot be spent as money off.')
        : spends
          ? rules.pointsToVoucher
              ? __('Spend your :name as cash off at :where, or on vouchers in the Mobile App.', where)
              : __('Spend your :name as cash off at :where.', where)
          : rules.pointsToVoucher
            ? __('Spend your :name on vouchers in the Mobile App.', where)
            : __(':Name cannot be spent as money off.', where);
    lines.push(earns ? `${__('Collect :name at :where.', { name: many, where: channelsText(rules.earnChannels) })} ${spending}` : spending);

    return { earn: earns ? namedPoints(rules.rate * (tier?.multiplier ?? 1), rules.pointsName) : null, lines };
}

/** A row of Loyalty Rules' Related Reward Pages: where another reward is set, and what it gives. */
export interface RelatedRewardRow {
    key: 'referrals' | 'birthday' | 'profile' | 'rewards';
    href: string;
    label: string;
    desc: string;
    /** "Off" while it gives nothing. */
    value?: string;
    to: string;
}

/**
 * Related Reward Pages (v1.1 `loyalty-settings.html`): Refer a Friend, Birthday Treat, Complete Your Profile and Points
 * to Voucher, in that order, each saying what it gives as saved (W11 deviation): the referral rewards, the Automation's
 * Voucher, "Off" while it is off, "Not set up yet" while there is none. A row the user cannot open is left out.
 */
export function relatedRewardRows(
    related: LoyaltyRelated,
    voucherNames: Record<string, string>,
    pointsName: { one: string; many: string },
    can: { referrals: boolean; vouchers: boolean },
): RelatedRewardRow[] {
    const rows: RelatedRewardRow[] = [];
    const referrals = related.referrals;

    if (can.referrals) {
        rows.push({
            key: 'referrals',
            href: '/referrals/rules',
            label: __('Refer a Friend'),
            desc: referrals.saved
                ? __(':referrer to the referrer, :member to the new member', {
                      referrer: referralRewardText(referrals.referrerReward, voucherNames, pointsName),
                      member: referralRewardText(referrals.memberReward, voucherNames, pointsName),
                  })
                : __('Not set up yet'),
            value: referrals.saved && !referrals.enabled ? __('Off') : undefined,
            to: __('Referral Rules'),
        });
    }

    const automation = (key: 'birthday' | 'profile', label: string, withVoucher: (voucher: string) => string, withoutVoucher: string): RelatedRewardRow => {
        const row = related[key];
        const voucher = row.voucherId === null ? null : (voucherNames[String(row.voucherId)] ?? null);

        return {
            key,
            href: row.href,
            label,
            desc: row.id === null ? __('Not set up yet') : voucher === null ? withoutVoucher : withVoucher(voucher),
            value: row.id !== null && !row.on ? __('Off') : undefined,
            to: row.name ?? (row.href.startsWith('/automations/build') ? __('New Automation') : __('All Automations')),
        };
    };

    rows.push(automation('birthday', __('Birthday Treat'), (voucher) => __(":voucher in the member's birthday month", { voucher }), __("A message in the member's birthday month")));
    rows.push(automation('profile', __('Complete Your Profile'), (voucher) => __(':voucher once, when name, birthday, email and gender are filled in', { voucher }), __('A message once, when name, birthday, email and gender are filled in')));

    if (can.vouchers) {
        rows.push({ key: 'rewards', href: rememberedLink('/rewards'), label: __('Points to Voucher'), desc: __('Which vouchers members can claim, and their points price'), to: __('Points-to-voucher') });
    }

    return rows;
}
