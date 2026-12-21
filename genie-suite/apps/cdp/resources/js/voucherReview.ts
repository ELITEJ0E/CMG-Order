import { __, formatDate, formatMoney, formatNumber } from '@/i18n';
import type { VoucherDistribution, VoucherPromo, VoucherTerms, VoucherValidityMode, VoucherWhoCanUseNames } from '@/types/cdp';
import {
    codeCountBad,
    datesText,
    dealSet,
    discountText,
    distributionName,
    isLineKind,
    orderTypesOf,
    promoText,
    sharedCodeBad,
    timesBad,
    usesText,
    validityText,
    voucherTypeLabel,
    whenText,
    whoCanUseText,
} from '@/vouchers';

/**
 * A new Voucher as set so far (CDP prototype v1.1 `voucher-builder.html` `S`), which the builder's checks and Review
 * rows read, and the Draft page reads again from what was saved (`voucher-draft.html` shows the builder's Review rows).
 * The terms are as they would be saved, null where not set; `timed` is When It Can Be Used's Set Days and Times;
 * Choose Outlets with none ticked is `outlet_ids` [] (null is every outlet), and Order Types with none ticked is
 * `order_types` [] (null is every type). Redeem with Points' price and redemptions per Member are numbers (NaN for what
 * is not one), redemptions null for Unlimited. Promo Code's settings as typed, its count a number (NaN for what is not
 * one). `names` names items and outlets by ID where the builder knows them; one with none reads as its ID. A line-level
 * Voucher's quantities and Buy X Get Y's percent off are numbers (NaN for what is not one); At a Discount with no
 * percent yet is NaN, as null is Free.
 */
export type VoucherBuild = {
    name: string;
    terms: VoucherTerms;
    timed: boolean;
    validity: { mode: VoucherValidityMode; days: number | null };
    who: VoucherWhoCanUseNames;
    caps: { total: number | null; perMember: number | null; perOutletDaily: number | null };
    /** Edit Terms' Availability, switched to Paused. */
    paused: boolean;
    distribution: VoucherDistribution | null;
    points: number | null;
    redemptionsPerMember: number | null;
    redeemUntil: string | null;
    /** Promo Code's settings, read when `distribution` is `promo_code`. */
    promo?: VoucherPromo | null;
    names?: { items: Record<string, string>; outlets: Record<string, string> };
};

/** The six steps (VC-19), by number: Offer, Eligibility, Schedule, Limits, Distribution, then Review. */
export const OFFER_STEP = 0;
export const ELIGIBILITY_STEP = 1;
export const SCHEDULE_STEP = 2;
export const LIMITS_STEP = 3;
export const DISTRIBUTION_STEP = 4;
export const REVIEW_STEP = 5;
/** The steps before Review, each a Review row or more. */
export const SET_STEPS = [OFFER_STEP, ELIGIBILITY_STEP, SCHEDULE_STEP, LIMITS_STEP, DISTRIBUTION_STEP];

/** The offer in words, once it has a value: a line-level deal once it is whole. */
export function buildOffer(build: VoucherBuild): string | null {
    const terms = build.terms;

    if (isLineKind(terms.kind)) {
        return dealSet(terms) ? discountText(terms, build.names?.items) : null;
    }

    return terms.amount !== null || terms.percent !== null || terms.points_multiplier !== null ? discountText(terms, build.names?.items) : null;
}

/**
 * The step a field is set on, where it differs by kind: a Free item's Minimum Subtotal is on the Offer step (v1.1), every
 * other Minimum Spend on Limits.
 */
export function minSpendStep(kind: VoucherTerms['kind']): number {
    return kind === 'free_item' ? OFFER_STEP : LIMITS_STEP;
}

/** The fields a line-level Voucher's deal is in, which Review's Voucher Details row reads. */
export const DEAL_FIELDS = ['deal_item_ids', 'get_item_id', 'buy_qty', 'get_qty', 'get_percent', 'deal_price'];

/** A line-level Voucher's Offer step, in v1.1's words and order (`errList` step 0). */
function dealMissing(terms: VoucherTerms, needs: Record<string, string>): void {
    const count = (value: number | null): boolean => value !== null && Number.isInteger(value) && value >= 1;
    const items = terms.deal_item_ids?.length ?? 0;

    switch (terms.kind) {
        case 'buy_1_free_1':
            if (items === 0) {
                needs.deal_item_ids = __('Choose the item to buy.');
            }

            break;
        case 'buy_x_get_y':
            if (!count(terms.buy_qty)) {
                needs.buy_qty = __('Enter a quantity of 1 or more.');
            }

            if (items === 0) {
                needs.deal_item_ids = __('Choose the item to buy.');
            }

            if (!count(terms.get_qty)) {
                needs.get_qty = __('Enter a quantity of 1 or more.');
            }

            if (!terms.get_item_id) {
                needs.get_item_id = __('Choose the item they get.');
            }

            if (terms.get_percent !== null && !(Number.isInteger(terms.get_percent) && terms.get_percent >= 1 && terms.get_percent <= 99)) {
                needs.get_percent = __('Enter a discount between 1% and 99%.');
            }

            break;
        case 'free_item':
            if (items === 0) {
                needs.deal_item_ids = __('Choose the free item.');
            }

            if (terms.min_spend < 0 || !Number.isFinite(terms.min_spend)) {
                needs.min_spend = __('Enter an amount of RM 0 or more.');
            }

            break;
        case 'bundle':
            if (items < 2) {
                needs.deal_item_ids = __('Choose at least 2 items for a bundle.');
            }

            if (!count(terms.deal_price)) {
                needs.deal_price = __('Enter a bundle price above RM 0.');
            }

            break;
        case 'member_price':
            if (items === 0) {
                needs.deal_item_ids = __('Choose an item.');
            }

            if (!count(terms.deal_price)) {
                needs.deal_price = __('Enter a member price above RM 0.');
            }

            break;
    }
}

/** What a step still needs before Create Voucher, by field, in v1.1's words (`errList`). */
export function buildMissing(build: VoucherBuild, step: number): Record<string, string> {
    const terms = build.terms;
    const needs: Record<string, string> = {};
    const count = (value: number | null): boolean => value !== null && Number.isInteger(value) && value >= 1;

    if (step === OFFER_STEP) {
        if (build.name.trim() === '') {
            needs.name = __('Enter a voucher name.');
        }

        if (isLineKind(terms.kind)) {
            dealMissing(terms, needs);
        } else if (terms.kind === 'bonus_points') {
            if (terms.points_multiplier === null) {
                needs.points_multiplier = __('Enter a multiplier from 1.5x to 10x, in halves.');
            }
        } else if (terms.kind === 'cash' || terms.discount_type === 'amount') {
            if (terms.amount === null) {
                needs.amount = terms.kind === 'cash' ? __('Enter the value.') : __('Enter the amount off.');
            }
        } else if (terms.percent === null) {
            needs.percent = __('Enter the percentage off.');
        }
    }

    if (step === ELIGIBILITY_STEP) {
        if (terms.who_can_use === 'tiers' && !terms.tier_codes?.length) {
            needs.tier_codes = __('Choose at least one tier.');
        }

        if (terms.who_can_use === 'segments' && !terms.segment_ids?.length) {
            needs.segment_ids = __('Choose at least one segment.');
        }

        if (terms.outlet_ids !== null && terms.outlet_ids.length === 0) {
            needs.outlet_ids = __('Choose at least one outlet, or switch to All outlets.');
        }

        // v1.1 `errList` step 1; none kept (null) is every type.
        if (terms.order_types !== null && terms.order_types.length === 0) {
            needs.order_types = __('Choose at least one order type.');
        }
    }

    if (step === SCHEDULE_STEP) {
        if (!terms.valid_from) {
            needs.valid_from = __('Choose the first day.');
        }

        // Until Paused (Direct to Wallet) has no last day.
        if (!terms.valid_until && build.validity.mode !== 'until_paused') {
            needs.valid_until = __('Choose the last day.');
        }

        if (build.timed && !terms.days?.length) {
            needs.days = __('Choose at least one day.');
        }

        if (build.timed && timesBad(terms.times)) {
            needs.times = __("End time must be after start time, and times can't overlap.");
        }
    }

    if (step === LIMITS_STEP && terms.uses_per_member !== null && !count(terms.uses_per_member)) {
        needs.uses_per_member = __('Enter at least 1 use per member.');
    }

    if (step === DISTRIBUTION_STEP) {
        if (build.distribution === null) {
            needs.distribution = __('Choose how members get this voucher.');
        }

        // v1.1's `errList`: the shared code by its form (the server says when another Voucher has it), the count by its range.
        if (build.distribution === 'promo_code' && build.promo?.kind === 'unique' && codeCountBad(build.promo.count)) {
            needs.promo_count = __('Enter between 1 and 100,000 codes.');
        } else if (build.distribution === 'promo_code' && build.promo?.kind !== 'unique' && sharedCodeBad(build.promo?.code)) {
            needs.promo_code = __('Use 4 to 16 letters or numbers, no spaces.');
        }

        if (build.distribution === 'points') {
            if (!count(build.points)) {
                needs.points = __('Enter points to redeem.');
            }

            if (build.redemptionsPerMember !== null && !count(build.redemptionsPerMember)) {
                needs.redemptions_per_member = __('Enter at least 1 redemption per member.');
            }
        }
    }

    return needs;
}

/** How Members get it, as Review and the Summary say it (v1.1 `distSummary`): "Redeem with points (300 points, 1 per member, until 5 Dec 2026)". */
export function distributionText(build: Pick<VoucherBuild, 'distribution' | 'points' | 'redemptionsPerMember' | 'redeemUntil' | 'promo'>): string | null {
    if (build.distribution === 'catalogue' || build.distribution === 'wallet') {
        return distributionName(build.distribution);
    }

    if (build.distribution === 'promo_code') {
        return promoText(build.promo ?? null);
    }

    if (build.distribution !== 'points') {
        return null;
    }

    const parts = [
        __(':points points', { points: formatNumber(build.points !== null && Number.isFinite(build.points) ? build.points : 0) }),
        build.redemptionsPerMember === null ? __('unlimited per member') : __(':count per member', { count: Number.isFinite(build.redemptionsPerMember) ? formatNumber(build.redemptionsPerMember) : '?' }),
        build.redeemUntil ? __('until :date', { date: formatDate(build.redeemUntil) }) : null,
    ].filter(Boolean);

    return __('Redeem with points (:details)', { details: parts.join(', ') });
}

/** Review's Outlets (v1.1 `outletText`): All outlets, the one outlet's name, "3 outlets", or None for Choose Outlets with none ticked. */
export function outletsText(ids: string[] | null, names: Record<string, string> = {}): string {
    if (ids === null) {
        return __('All outlets');
    }

    if (ids.length === 0) {
        return __('None');
    }

    return ids.length === 1 ? (names[ids[0]] ?? ids[0]) : __(':count outlets', { count: formatNumber(ids.length) });
}

/** A Review row: the part of the Voucher, its value, the step that sets it, and whether it is still missing. */
export type ReviewRow = { key: string; value: string | null; step: number; miss: boolean };

/**
 * Review's rows (v1.1 `reviewRows`): each part of the Voucher, or "Not set" and the step that sets it. A row is
 * missing when its step still needs one of its fields, or when the server found something on one (`errors`).
 */
export function reviewRows(build: VoucherBuild, errors: Record<string, unknown> = {}): ReviewRow[] {
    const terms = build.terms;
    const cash = terms.kind === 'cash';
    // A line-level Voucher has no Minimum Spend in Limits: a Free item's is in its offer (v1.1 `MONEY_OFF`).
    const lines = isLineKind(terms.kind);
    const cap = build.caps;
    const offer = buildOffer(build);
    const dates = datesText(terms, build.validity.mode);
    const missing = SET_STEPS.map((step) => buildMissing(build, step));
    const has = (step: number, fields: string[]): boolean => fields.some((field) => missing[step][field] !== undefined || Object.keys(errors).some((key) => key.split('.')[0] === field));
    const limits = [
        usesText(terms),
        !cash && !lines && terms.min_spend > 0 ? __('Min. :amount', { amount: formatMoney(terms.min_spend, 'MYR') }) : null,
        __('Total cap: :cap', { cap: cap.total === null ? __('No limit') : formatNumber(cap.total) }),
        cap.perMember === null ? null : __('Copies per member: :cap', { cap: formatNumber(cap.perMember) }),
        __('Daily outlet cap: :cap', { cap: cap.perOutletDaily === null ? __('No limit') : formatNumber(cap.perOutletDaily) }),
        cash ? null : terms.stackable ? __('Stackable') : __('Not stackable'),
        build.paused ? __('Paused') : null,
    ];
    // v1.1: "None" until one is ticked.
    const orderTypes = orderTypesOf(terms.order_types) ?? __('None');

    return [
        { key: __('Voucher Name'), value: build.name.trim() || null, step: OFFER_STEP, miss: has(OFFER_STEP, ['name']) },
        {
            key: __('Voucher Details'),
            value: offer ? `${voucherTypeLabel({ kind: terms.kind, terms })}, ${offer}` : null,
            step: OFFER_STEP,
            miss: has(OFFER_STEP, ['kind', 'discount_type', 'amount', 'percent', 'max_discount', 'points_multiplier', ...DEAL_FIELDS, ...(minSpendStep(terms.kind) === OFFER_STEP ? ['min_spend'] : [])]),
        },
        { key: __('Who Can Use It'), value: whoCanUseText(build.who), step: ELIGIBILITY_STEP, miss: has(ELIGIBILITY_STEP, ['who_can_use', 'tier_codes', 'segment_ids']) },
        { key: __('Outlets'), value: outletsText(terms.outlet_ids, build.names?.outlets), step: ELIGIBILITY_STEP, miss: has(ELIGIBILITY_STEP, ['outlet_ids']) },
        {
            // Usable at is the Mobile App alone (PD-2).
            key: __('Order Types and Usable at'),
            value: __(':types on :channels', { types: orderTypes, channels: __('Mobile App') }),
            step: ELIGIBILITY_STEP,
            miss: has(ELIGIBILITY_STEP, ['order_types']),
        },
        {
            key: __('Schedule'),
            value: dates ? [dates, validityText(build.validity), whenText(terms)].filter(Boolean).join(', ') : null,
            step: SCHEDULE_STEP,
            miss: has(SCHEDULE_STEP, ['valid_from', 'valid_until', 'validity', 'validity_days', 'days', 'times', 'not_on_public_holidays']),
        },
        {
            key: __('Limits'),
            value: limits.filter(Boolean).join(', '),
            step: LIMITS_STEP,
            miss: has(LIMITS_STEP, [...(minSpendStep(terms.kind) === LIMITS_STEP ? ['min_spend'] : []), 'uses_per_member', 'uses_period', 'cap_total', 'cap_per_member', 'daily_cap_per_outlet', 'stackable', 'paused']),
        },
        {
            key: __('Distribution'),
            value: distributionText(build),
            step: DISTRIBUTION_STEP,
            miss: has(DISTRIBUTION_STEP, ['distribution', 'points', 'redemptions_per_member', 'redeem_until', 'promo_kind', 'promo_code', 'promo_count', 'promo_prefix', 'promo_suffix', 'promo_who']),
        },
    ].map((row) => ({ ...row, miss: row.miss || row.value === null }));
}
