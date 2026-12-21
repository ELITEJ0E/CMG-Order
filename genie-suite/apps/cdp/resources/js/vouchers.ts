import { dayOf, dayText, rangeEnds } from '@/campaignPage';
import { __, formatDate, formatMoney, formatMoneyWhole, formatNumber, formatWeekday } from '@/i18n';
import { orderTypeLabel } from '@/members';
import { shortClockText } from '@/messaging';
import { periodSearch } from '@/periodScope';
import type {
    RewardRow,
    VoucherCodeBatchRow,
    VoucherCodePlace,
    VoucherDistribution,
    VoucherIssueSource,
    VoucherKind,
    VoucherLineKind,
    VoucherPromo,
    VoucherPromoWho,
    VoucherRow,
    VoucherStageInfo,
    VoucherStageKey,
    VoucherStatus,
    VoucherTerms,
    VoucherTimeWindow,
    VoucherUsesPeriod,
    VoucherValidityMode,
    VoucherWhoCanUseNames,
} from '@/types/cdp';

// A Voucher's terms in words (slice 7), as staff check them before saving and issuing. Call these during render.

export const ORDER_TYPES = ['dine_in', 'pickup', 'delivery'] as const;

/** Whether the types are every order type: a Voucher for any order, which its terms keep as none (null). */
export function everyOrderType(types: readonly string[]): boolean {
    return ORDER_TYPES.every((type) => types.includes(type));
}

/**
 * A Voucher's Order Types in words (v1.1 `voucher-model.js:113`): its types, every type for none kept (any), or null
 * when none is ticked yet.
 */
export function orderTypesOf(types: readonly string[] | null): string | null {
    const shown = types ?? ORDER_TYPES;

    return shown.length ? shown.map(orderTypeLabel).join(', ') : null;
}

export function voucherKindLabel(kind: VoucherKind): string {
    return {
        discount: __('Discount voucher'),
        cash: __('Cash voucher'),
        bonus_points: __('Bonus points voucher'),
        buy_1_free_1: __('Buy 1 Free 1 voucher'),
        buy_x_get_y: __('Buy X Get Y voucher'),
        free_item: __('Free item voucher'),
        member_price: __('Member price voucher'),
        bundle: __('Bundle voucher'),
    }[kind];
}

/** The line-level kinds (v1.1's Buy 1 Free 1, Buy X Get Y, Free item, Member price, Bundle), in v1.1's tile order. */
export const LINE_KINDS: VoucherLineKind[] = ['buy_1_free_1', 'buy_x_get_y', 'free_item', 'member_price', 'bundle'];

/** Whether a kind is worked out on the order's lines, naming its own items (no Eligible Items, no Minimum Spend but a Free item's). */
export function isLineKind(kind: VoucherKind | null | undefined): kind is VoucherLineKind {
    return LINE_KINDS.includes(kind as VoucherLineKind);
}

/** A bonus points multiplier in percent as staff read it, e.g. "×2" or "×1.5". */
export function multiplierText(percent: number): string {
    return `×${formatNumber(percent / 100)}`;
}

export function voucherStatusLabel(status: VoucherStatus): string {
    return { draft: __('Draft'), active: __('Active'), paused: __('Paused'), ended: __('Ended') }[status];
}

/**
 * Where a Voucher is in its life (CDP prototype v1.1 `vouchers.html`'s tabs and the record's chip): the server works it
 * out (VoucherStage, HITL 104), since Ready and Scheduled depend on what gives it; these only name it.
 */
export type VoucherStage = VoucherStageKey;

/** A Voucher's page, opened from Voucher Performance for the same dates and comparison: its Performance tab follows them. */
export function voucherPageHref(id: number | string, query: Record<string, string> | undefined): string {
    return `/vouchers/${id}${periodSearch(query ?? {})}`;
}

/** Today in Malaysia, where the Vouchers' days are, as YYYY-MM-DD. */
export function malaysianToday(): string {
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kuala_Lumpur' }).format(new Date());
}

export function voucherStageLabel(stage: VoucherStage): string {
    return { running: __('Running'), scheduled: __('Scheduled'), paused: __('Paused'), ready: __('Ready'), draft: __('Draft'), ended: __('Ended') }[stage];
}

/** The stage chip's tone, as the design system's status chip; Ready is v1.1's plain tag, with no dot. */
export function voucherStageTone(stage: VoucherStage): string {
    return { running: 'status-chip--good', scheduled: 'status-chip--brand', paused: 'status-chip--warn', ready: 'status-chip--plain', draft: '', ended: 'status-chip--muted' }[stage];
}

/**
 * The stage's note (`voucher-data.js` `statusOf`'s sub): a Ready Voucher is not in a campaign yet; a Scheduled one
 * starts on its first day, or sends with its Campaign's first send. Null for the other stages.
 */
export function voucherStageNote(stage: VoucherStageInfo): string | null {
    if (stage.key === 'ready') {
        return __('Not in a campaign yet');
    }

    if (stage.key !== 'scheduled') {
        return null;
    }

    if (stage.startsOn === null) {
        return stage.campaign === null ? null : __('Sends with :campaign, on a day not set yet', { campaign: stage.campaign });
    }

    return stage.campaign === null
        ? __('Starts :date', { date: formatDate(stage.startsOn) })
        : __('Sends :date, in :campaign', { date: formatDate(stage.startsOn), campaign: stage.campaign });
}

/**
 * The days it is issued, the header's Runs (v1.1 `voucher-data.js` `issueText`): "Not started" before anything gives
 * it; a Scheduled Voucher from its start (its first day, or its Campaign's first send); a live or paused one from its
 * first issue, or its first day if nothing has issued it yet, "ongoing"; an ended one to the day it ended, or its last
 * day. The tip says what to know: the stage's note, or v1.1's sub (paused, issuing ended); a Direct to Wallet one's,
 * whether it is in Wallets (ADR-049). Call this during render.
 */
export function voucherRuns(voucher: Pick<VoucherRow, 'stage' | 'issuedAt' | 'endedAt' | 'terms' | 'expired' | 'distribution'>, today: string): { text: string; tip: string } {
    const direct = voucher.distribution === 'wallet';
    const stage = voucher.stage;
    const ongoing = (from: string): string => __(':from – ongoing', { from: dayText(from, today) });

    if (stage.key === 'draft' || stage.key === 'ready') {
        return { text: __('Not started'), tip: stage.key === 'ready' ? __('Not in a campaign yet') : __('Not finished yet') };
    }

    if (stage.key === 'scheduled') {
        const tip = voucherStageNote(stage) ?? __('Not started yet');

        return { text: stage.startsOn === null ? __('Not started') : ongoing(stage.startsOn), tip };
    }

    // Every Voucher but a draft has its days; a direct one runs from its first day, in Wallets.
    const from = voucher.issuedAt && !direct ? dayOf(voucher.issuedAt) : (voucher.terms.valid_from ?? today);

    if (stage.key === 'ended') {
        const until = voucher.endedAt ? dayOf(voucher.endedAt) : (voucher.terms.valid_until ?? from);
        const [first, last] = rangeEnds(from, until < from ? from : until, today);

        return {
            text: first === last ? first : __(':from – :until', { from: first, until: last }),
            tip: voucher.expired ? __('Issuing ended; every copy has expired') : __('Issuing ended; issued copies still work'),
        };
    }

    if (stage.key === 'paused') {
        return { text: ongoing(from), tip: direct ? __('Paused; out of Wallets until resumed') : __('Issuing paused; issued copies still work') };
    }

    if (direct) {
        return { text: ongoing(from), tip: __('In eligible members\' Wallets') };
    }

    return { text: ongoing(from), tip: voucher.issuedAt ? __('First issued :date', { date: dayText(from, today, true) }) : __('Not issued yet') };
}

/**
 * The Wallet Preview's terms line (CDP prototype v1.1 `voucher-builder.html`'s `wTerms`): how long a copy lasts, the
 * minimum spend, and the days and times it can be used once they are whole (not the public holidays, as v1.1's), e.g. "Valid 14 days from
 * issue, min spend RM 40, Mon–Fri, 2pm–5pm"; "Validity not set" until any of them is. Short, as v1.1's, so it keeps to
 * one line in a 336px aside.
 */
export function walletTerms(
    terms: Pick<VoucherTerms, 'kind' | 'min_spend' | 'valid_until' | 'days' | 'times'> | null,
    validity: { mode: VoucherValidityMode; days: number | null },
): string {
    // Not while the builder's days or times are unfinished: no day chosen, or times that overlap (v1.1).
    const hours = terms && terms.days?.length !== 0 && !timesBad(terms.times) ? hoursText(terms) : null;
    const parts = [
        validity.mode === 'until_paused'
            ? __('Until paused')
            : validity.mode === 'days' && validity.days
            ? __('Valid :count days from issue', { count: validity.days })
            : validity.mode === 'month_end'
              ? __('Valid to the end of the birthday month, or the month issued')
              : terms?.valid_until
                ? __('Valid until :date', { date: formatDate(terms.valid_until) })
                : null,
        // A Free item's Minimum Subtotal is in its offer, as v1.1's (`MONEY_OFF`).
        terms && terms.kind !== 'cash' && !isLineKind(terms.kind) && terms.min_spend > 0 ? __('min spend :amount', { amount: ringgitText(terms.min_spend) }) : null,
        hours,
    ].filter(Boolean);

    return parts.length ? parts.join(', ') : __('Validity not set');
}

/** An amount in sen as ringgit, whole when it has no sen: "RM 40", "RM 12.50". */
export function ringgitText(sen: number): string {
    return sen % 100 === 0 ? formatMoneyWhole(sen, 'MYR') : formatMoney(sen, 'MYR');
}

/**
 * Whether a Voucher goes out in Campaigns (v1.1's "Sent in a campaign", `voucher-model.js` `kind`), which the page's
 * main action follows: a Campaign, an Automation or staff gave it, or nothing gives it yet, since a Campaign is how one
 * is first given. Otherwise only a Reward in the shop (v1.1's Claim with points) or a tier's or referral's reward (its
 * Member offer) gives it.
 */
export function sentInCampaigns(givenThrough: VoucherIssueSource[]): boolean {
    return givenThrough.length === 0 || givenThrough.some((source) => source === 'campaign' || source === 'automation' || source === 'segment');
}

/**
 * The kind of benefit, the prototype's Type: what All Vouchers' Type column shows and filters by. A line-level kind is
 * its own type (`Voucher::type()`).
 */
export type VoucherType = 'amount' | 'amount_items' | 'percent' | 'percent_items' | 'cash' | 'bonus_points' | 'bonus_points_items' | VoucherLineKind;

export const VOUCHER_TYPES: VoucherType[] = ['amount', 'amount_items', 'percent', 'percent_items', 'cash', 'bonus_points', 'bonus_points_items', ...LINE_KINDS];

export function voucherTypeOf(voucher: Pick<VoucherRow, 'kind' | 'terms'>): VoucherType {
    if (voucher.kind === 'cash') {
        return 'cash';
    }

    if (isLineKind(voucher.kind)) {
        return voucher.kind;
    }

    const items = voucher.terms.menu_item_ids !== null;

    if (voucher.kind === 'bonus_points') {
        return items ? 'bonus_points_items' : 'bonus_points';
    }

    if (voucher.terms.discount_type === 'percent') {
        return items ? 'percent_items' : 'percent';
    }

    return items ? 'amount_items' : 'amount';
}

/** A type's name, as v1.1 keeps it (`voucher-data.js` `TYPES`): "Amount off", "Buy 1 Free 1", "Free item". */
export function voucherTypeName(type: VoucherType): string {
    return {
        amount: __('Amount off'),
        amount_items: __('Amount off, on items'),
        percent: __('Percentage'),
        percent_items: __('Percentage, on items'),
        cash: __('Cash voucher'),
        bonus_points: __('Bonus points'),
        bonus_points_items: __('Bonus points, on items'),
        buy_1_free_1: __('Buy 1 Free 1'),
        buy_x_get_y: __('Buy X Get Y'),
        free_item: __('Free item'),
        member_price: __('Member price'),
        bundle: __('Bundle'),
    }[type];
}

export function voucherTypeLabel(voucher: Pick<VoucherRow, 'kind' | 'terms'>): string {
    return voucherTypeName(voucherTypeOf(voucher));
}

/**
 * How Members get it, as v1.1 names a way in sentences, rows and filters (`VOUCHERS.distName`): "Save to catalogue",
 * "Redeem with points", "Direct to wallet". Step 5's tiles keep v1.1's Title Case.
 */
export function distributionName(way: VoucherDistribution): string {
    return { catalogue: __('Save to catalogue'), points: __('Redeem with points'), wallet: __('Direct to wallet'), promo_code: __('Promo code') }[way];
}

/** How an Offer Issue gave it. */
export function issueSourceLabel(source: VoucherIssueSource): string {
    return { campaign: __('Campaign'), automation: __('Automation'), reward: __('Points (Reward)'), segment: __('Issued by staff'), test: __('Test Members only'), tier: __('Tier reward'), referral: __('Referral'), wallet: __('Direct to wallet'), promo_code: __('Promo code') }[source];
}

// ---- Promo codes (CDP prototype v1.1 `voucher-builder.html` Promo Code, `voucher.html` Codes tab; ADR-050).

/** v1.1's alphabet for unique codes: no I, O, 0 or 1, which read alike (VoucherCodes::ALPHABET). */
export const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

/** The most codes in a batch (VoucherCodes::MAX_CODES). */
export const MAX_CODES = 100000;

/** A code as typed, as kept: in capitals, anything other than A-Z and 0-9 dropped (v1.1 `cleanCode`). */
export function cleanCode(value: string | null | undefined): string {
    return String(value ?? '')
        .toUpperCase()
        .replace(/[^A-Z0-9]/g, '');
}

/** A name's initials, as a prefix, e.g. "HH" for Hungry House: up to 6 letters or numbers; '' for none. */
export function codeInitials(name: string | null | undefined): string {
    return String(name ?? '')
        .trim()
        .split(/\s+/)
        .map((word) => cleanCode(word).slice(0, 1))
        .join('')
        .slice(0, 6);
}

/**
 * Suggest's shared code (v1.1 `codeSuggest`): the Voucher's name in capitals, words joined, the first 12 characters;
 * when that is shorter than 4, the Tenant's initials and "MEMBER", as v1.1's "HHMEMBER".
 */
export function suggestCode(name: string, tenantName: string | null | undefined): string {
    const code = name
        .toUpperCase()
        .replace(/[^A-Z0-9 ]/g, '')
        .split(/\s+/)
        .filter(Boolean)
        .join('')
        .slice(0, 12);

    return code.length >= 4 ? code : `${codeInitials(tenantName)}MEMBER`;
}

/**
 * Example unique codes (v1.1 `sampleCodes`): the prefix, six characters from the alphabet and the suffix, from v1.1's
 * fixed seed, so the same ones show each time. The real codes are random, made as the Voucher goes live.
 */
export function sampleCodes(count: number, prefix: string | null, suffix: string | null): string[] {
    let seed = 7;

    return Array.from({ length: count }, () => {
        let random = '';

        for (let index = 0; index < 6; index++) {
            seed = (seed * 9301 + 49297) % 233280;
            random += CODE_ALPHABET[Math.floor((seed / 233280) * CODE_ALPHABET.length)];
        }

        return cleanCode(prefix) + random + cleanCode(suffix);
    });
}

/** Whether a shared code is one the server takes: 4 to 16 letters or numbers once cleaned. */
export function sharedCodeBad(code: string | null | undefined): boolean {
    return !/^[A-Z0-9]{4,16}$/.test(cleanCode(code));
}

/** Whether How Many Codes is not a whole number from 1 to 100,000. */
export function codeCountBad(count: number | null): boolean {
    return count === null || !Number.isInteger(count) || count < 1 || count > MAX_CODES;
}

/**
 * A promo Voucher's way in words (v1.1 `distSummary`): "Promo code (500 unique codes, e.g. HHK7M2QP)", or "Promo code
 * (TEATIME50)", or "Promo code" with no code yet. `example` is a real code once there is one.
 */
export function promoText(promo: Pick<VoucherPromo, 'kind' | 'code' | 'count' | 'prefix' | 'suffix'> | null, example: string | null = null): string {
    if (promo?.kind === 'unique') {
        return __('Promo code (:count unique codes, e.g. :code)', { count: formatNumber(promo.count ?? 0), code: example ?? sampleCodes(1, promo.prefix, promo.suffix)[0] });
    }

    return promo?.code ? __('Promo code (:code)', { code: promo.code }) : __('Promo code');
}

/** The Summary rail's sub (v1.1 `distParts`): "500 unique codes", the shared code, or "Code not set". */
export function promoSub(promo: Pick<VoucherPromo, 'kind' | 'code' | 'count'> | null): string {
    if (promo?.kind === 'unique') {
        return __(':count unique codes', { count: formatNumber(promo.count ?? 0) });
    }

    return promo?.code ? promo.code : __('Code not set');
}

/** Who Can Collect the Code's words, for the Change Log and the Terms. */
export function promoWhoLabel(who: VoucherPromoWho): string {
    return { any: __('Any member'), new: __('New members only'), existing: __('Existing members only') }[who];
}

/** Where staff share a batch, in Add Voucher Codes' order (VoucherCodes::PLACES). */
export const VOUCHER_CODE_PLACES: VoucherCodePlace[] = ['instagram', 'facebook', 'tiktok', 'influencer', 'posters', 'other'];

/** Where a batch is shared, by name (Add Voucher Codes' places). */
export function codePlaceLabel(place: VoucherCodePlace): string {
    return { instagram: __('Instagram'), facebook: __('Facebook'), tiktok: __('TikTok'), influencer: __('Influencer'), posters: __('Posters'), other: __('Other') }[place];
}

/**
 * A Code Batch's name (v1.1 `voucher.html` Codes tab): a shared code itself, "TEATIME50"; a batch for a place, "HH
 * (Instagram), e.g. HHK7M2QP"; the builder's unique batch, "First batch, e.g. HHK7M2QPMY".
 */
export function codeBatchLabel(batch: Pick<VoucherCodeBatchRow, 'kind' | 'place' | 'prefix' | 'example'>): string {
    if (batch.kind === 'shared') {
        return batch.example ?? '';
    }

    const name = batch.place === null ? __('First batch') : batch.prefix ? __(':prefix (:place)', { prefix: batch.prefix, place: codePlaceLabel(batch.place) }) : codePlaceLabel(batch.place);

    return batch.example ? __(':name, e.g. :code', { name, code: batch.example }) : name;
}

/** A Code Batch's Kind of Code (v1.1). */
export function codeKindLabel(kind: VoucherCodeBatchRow['kind']): string {
    return kind === 'shared' ? __('One code for all members') : __('Unique single-use codes');
}

/** How long each copy can be used, e.g. "14 days from issue", or "Until paused" (Direct to Wallet). */
export function validityText(validity: { mode: VoucherValidityMode; days: number | null }): string | null {
    if (validity.mode === 'until_paused') {
        return __('Until paused');
    }

    if (validity.mode === 'days') {
        return __(':count days from issue', { count: validity.days ?? 0 });
    }

    return validity.mode === 'month_end' ? __('To the end of the birthday month, or the month issued') : null;
}

/** How long each copy lasts, short, for a list's Valid For: "30 days", "To month end", "Until 31 Dec 2026", or "Until paused". */
export function validForText(validity: { mode: VoucherValidityMode; days: number | null }, validUntil: string | null): string {
    if (validity.mode === 'until_paused') {
        return __('Until paused');
    }

    if (validity.mode === 'days') {
        return validity.days === 1 ? __('1 day') : __(':days days', { days: formatNumber(validity.days ?? 0) });
    }

    // Only a draft has no last day yet.
    return validity.mode === 'month_end' ? __('To month end') : validUntil ? __('Until :date', { date: formatDate(validUntil) }) : __('Not set');
}

/**
 * The first and last days, e.g. "1 Nov 2026 to 30 Nov 2026", or for Until Paused (`mode`), the first: "From 1 Nov
 * 2026"; null until they are set (a draft's may not be).
 */
export function datesText(terms: Pick<VoucherTerms, 'valid_from' | 'valid_until'> | null, mode?: VoucherValidityMode): string | null {
    if (mode === 'until_paused') {
        return terms?.valid_from ? __('From :from', { from: formatDate(terms.valid_from) }) : null;
    }

    return terms?.valid_from && terms.valid_until ? __(':from to :until', { from: formatDate(terms.valid_from), until: formatDate(terms.valid_until) }) : null;
}

/** The terms a line-level Voucher's offer reads (`discountText`). */
type DealTerms = Pick<VoucherTerms, 'deal_item_ids' | 'get_item_id' | 'buy_qty' | 'get_qty' | 'get_percent' | 'deal_price' | 'min_spend'>;

/**
 * The value alone, e.g. "RM 5.00 off the order", "10% off Rice, up to RM 20.00", "RM 10.00 cash", "×2 points on the order", or a line-level
 * Voucher's v1.1 sentence (`voucher-builder.html` `benefitText`): "Buy one Iced Milo, get one free", "Buy 2 × Kopi, get
 * 1 × Kaya Toast at 50% off", "A free Teh Tarik with a subtotal of RM 30 or more", "Nasi Lemak for RM 9.90", "Burger +
 * Fries for RM 15.90"; "?" for what is not set yet, as v1.1's. Its items by name where `itemNames` has one, else by ID.
 */
export function discountText(
    terms: Pick<VoucherTerms, 'discount_type' | 'amount' | 'percent' | 'max_discount'> &
        Partial<Pick<VoucherTerms, 'kind' | 'menu_item_ids' | 'points_multiplier'>> &
        Partial<DealTerms>,
    itemNames: Record<string, string> = {},
): string {
    const items = terms.menu_item_ids?.map((id) => itemNames[id] ?? id).join(', ');

    if (terms.kind === 'cash') {
        return __(':amount cash, paid after tax', { amount: formatMoney(terms.amount ?? 0, 'MYR') });
    }

    if (terms.kind === 'bonus_points') {
        const times = multiplierText(terms.points_multiplier ?? 100);

        return items ? __(':times points on :items', { times, items }) : __(':times points on the order', { times });
    }

    if (isLineKind(terms.kind)) {
        return dealText(terms.kind, terms, itemNames);
    }

    return discountTextOnly(terms, items || null);
}

/** A line-level Voucher's offer (v1.1 `benefitText`). */
function dealText(kind: VoucherLineKind, terms: Partial<DealTerms>, itemNames: Record<string, string>): string {
    const name = (id: string | null | undefined): string => (id ? (itemNames[id] ?? id) : '?');
    const item = name(terms.deal_item_ids?.[0]);
    const count = (value: number | null | undefined): string => (value == null || !Number.isFinite(value) ? '?' : formatNumber(value));
    const price = terms.deal_price == null ? '?' : formatMoney(terms.deal_price, 'MYR');

    switch (kind) {
        case 'buy_1_free_1':
            return __('Buy one :item, get one free', { item });
        case 'buy_x_get_y': {
            const deal = { buy: count(terms.buy_qty), item, get: count(terms.get_qty), got: name(terms.get_item_id) };

            return terms.get_percent == null
                ? __('Buy :buy × :item, get :get × :got free', deal)
                : __('Buy :buy × :item, get :get × :got at :percent% off', { ...deal, percent: count(terms.get_percent) });
        }
        case 'free_item':
            return terms.min_spend ? __('A free :item with a subtotal of :amount or more', { item, amount: ringgitText(terms.min_spend) }) : __('A free :item', { item });
        case 'member_price':
            return __(':item for :price', { item, price });
        case 'bundle':
            return __(':items for :price', { items: terms.deal_item_ids?.length ? terms.deal_item_ids.map(name).join(' + ') : '?', price });
    }
}

/**
 * Whether a line-level Voucher's deal is whole, as Create takes it (v1.1 `benefitMissing`): its items, Buy X Get Y's
 * quantities and percent off, a Member price's or a Bundle's price above RM 0. Not for the other kinds.
 */
export function dealSet(terms: Pick<VoucherTerms, 'kind'> & Partial<DealTerms>): boolean {
    const count = (value: number | null | undefined): boolean => typeof value === 'number' && Number.isInteger(value) && value >= 1;
    const items = terms.deal_item_ids?.length ?? 0;

    switch (terms.kind) {
        case 'buy_1_free_1':
        case 'free_item':
            return items >= 1 && (terms.kind !== 'free_item' || (terms.min_spend ?? 0) >= 0);
        case 'buy_x_get_y':
            return (
                items >= 1 &&
                !!terms.get_item_id &&
                count(terms.buy_qty) &&
                count(terms.get_qty) &&
                (terms.get_percent == null || (Number.isInteger(terms.get_percent) && terms.get_percent >= 1 && terms.get_percent <= 99))
            );
        case 'member_price':
            return items >= 1 && count(terms.deal_price);
        case 'bundle':
            return items >= 2 && count(terms.deal_price);
        default:
            return false;
    }
}

/** The items a line-level Voucher names, the item got last: its Terms' Items. */
export function dealItems(terms: Pick<VoucherTerms, 'deal_item_ids' | 'get_item_id'>): string[] {
    return [...new Set([...(terms.deal_item_ids ?? []), ...(terms.get_item_id ? [terms.get_item_id] : [])])];
}

/** An amount or a percentage off, on the items or "the order" (v1.1 `benefitText`'s target). */
function discountTextOnly(terms: Pick<VoucherTerms, 'discount_type' | 'amount' | 'percent' | 'max_discount'>, items: string | null): string {
    const target = items ?? __('the order');

    if (terms.discount_type === 'amount') {
        return __(':amount off :target', { amount: formatMoney(terms.amount ?? 0, 'MYR'), target });
    }

    return terms.max_discount
        ? __(':percent% off :target, up to :max', { percent: terms.percent ?? 0, target, max: formatMoney(terms.max_discount, 'MYR') })
        : __(':percent% off :target', { percent: terms.percent ?? 0, target });
}

/** Days of the week as runs, e.g. "Mon–Thu, Sat", or "Every day" (v1.1 `dayText`). */
export function daysText(days: number[]): string {
    const sorted = [...new Set(days)].sort((a, b) => a - b);

    if (sorted.length === 7) {
        return __('Every day');
    }

    const runs: number[][] = [];

    for (const day of sorted) {
        const run = runs.at(-1);

        if (run && run.at(-1) === day - 1) {
            run.push(day);
        } else {
            runs.push([day]);
        }
    }

    return runs.map((run) => (run.length > 2 ? `${formatWeekday(run[0])}–${formatWeekday(run.at(-1) as number)}` : run.map(formatWeekday).join(', '))).join(', ');
}

/** A time in the day as v1.1 writes a Voucher's (`hm`): "2pm", "2:30pm", "12am", and 24:00 as "midnight". */
export function timeText(time: string): string {
    return time.slice(0, 5) === '24:00' ? __('midnight') : shortClockText(time);
}

/** The times in the day (v1.1 `winText`): "2pm–5pm and 7pm–9pm", or "all day" for none or one from 12am to midnight. */
export function windowsText(times: VoucherTimeWindow[] | null): string {
    if (!times?.length || (times.length === 1 && times[0].starts_at === '00:00' && times[0].ends_at === '24:00')) {
        return __('all day');
    }

    return times.map((window) => `${timeText(window.starts_at)}–${timeText(window.ends_at)}`).join(` ${__('and')} `);
}

/**
 * The days and times it can be used, "Mon–Fri, 2pm–5pm", or "Every day, 2pm–5pm" for times on no days named (a
 * Voucher's no days are every day); null when any time. The builder's Set Days and Times with no day chosen yet has
 * days [], which reads as its times alone, as v1.1's `whenText` does.
 */
export function hoursText(terms: Pick<VoucherTerms, 'days' | 'times'>): string | null {
    if (!terms.days) {
        return terms.times?.length ? `${__('Every day')}, ${windowsText(terms.times)}` : null;
    }

    return terms.days.length ? `${daysText(terms.days)}, ${windowsText(terms.times)}` : windowsText(terms.times);
}

/** Whether a time ends at or before it starts, or two overlap (v1.1 `winBad`). */
export function timesBad(times: VoucherTimeWindow[] | null): boolean {
    return (times ?? []).some(
        (window, i, all) => window.ends_at <= window.starts_at || all.some((other, j) => j !== i && window.starts_at < other.ends_at && other.starts_at < window.ends_at),
    );
}

/**
 * When it can be used (v1.1 `whenText`; All Vouchers' Days and Times, the Terms' When): "Mon–Fri, 2pm–5pm", or
 * "Any time", then ", not on public holidays".
 */
export function whenText(terms: Pick<VoucherTerms, 'days' | 'times' | 'not_on_public_holidays'>): string {
    const when = hoursText(terms) ?? __('Any time');

    return terms.not_on_public_holidays ? __(':when, not on public holidays', { when }) : when;
}

/**
 * Every term in one line, e.g. "RM5 off, on a bill of RM30 or more · Mon–Thu, 2pm–5pm · Pickup · 1 Nov 2026 to 31 Dec
 * 2026".
 */
export function termsText(terms: VoucherTerms): string {
    const parts = [
        terms.kind !== 'cash' && !isLineKind(terms.kind) && terms.min_spend > 0 ? __(':discount, on a bill of :amount or more', { discount: discountText(terms), amount: formatMoney(terms.min_spend, 'MYR') }) : discountText(terms),
    ];

    if (hoursText(terms) || terms.not_on_public_holidays) {
        parts.push(whenText(terms));
    }

    if (terms.order_types?.length) {
        parts.push(terms.order_types.map(orderTypeLabel).join(', '));
    }

    if (terms.outlet_ids?.length) {
        parts.push(__('At :outlets', { outlets: terms.outlet_ids.join(', ') }));
    }

    const dates = datesText(terms);

    if (dates) {
        parts.push(dates);
    }

    return parts.join(' · ');
}

/** Draft, Paused, Ended, Expired or Not issued yet; null for an active Voucher being issued. */
export function voucherState(voucher: Pick<VoucherRow, 'ended' | 'expired' | 'issuedAt'> & Partial<Pick<VoucherRow, 'status'>>): string | null {
    if (voucher.ended || voucher.status === 'ended') {
        return __('Ended');
    }

    if (voucher.status === 'draft') {
        return __('Draft');
    }

    if (voucher.status === 'paused') {
        return __('Paused');
    }

    if (voucher.expired) {
        return __('Expired');
    }

    return voucher.issuedAt === null ? __('Not issued yet') : null;
}

/** The caps in words, e.g. "1,000 copies, 1 per Member, 50 uses a day per outlet"; null for no cap. */
export function capsText(caps: VoucherRow['caps']): string | null {
    const parts = [
        caps.total === null ? null : __(':count copies', { count: formatNumber(caps.total) }),
        caps.perMember === null ? null : __(':count per Member', { count: caps.perMember }),
        caps.perOutletDaily === null ? null : __(':count uses a day per outlet', { count: formatNumber(caps.perOutletDaily) }),
    ].filter(Boolean);

    return parts.length ? parts.join(', ') : null;
}

/**
 * The share of its units a Buy 1 Free 1 or a Buy X Get Y takes off, in percent (V14): the units got, free or at their
 * percent off, over all the units a use takes. Buy 1 Free 1 is 50, Buy 2 Get 1 free 33⅓, Buy 1 Get 1 at 50% off 25.
 * Null for any other kind, or while its quantities are not whole numbers of 1 or more or its percent is empty (NaN).
 */
export function dealShare(deal: { kind: VoucherKind; buy_qty?: number | null; get_qty?: number | null; get_percent?: number | null }): number | null {
    const count = (value: number | null | undefined): value is number => typeof value === 'number' && Number.isInteger(value) && value >= 1;

    if (deal.kind === 'buy_1_free_1') {
        return 50;
    }

    if (deal.kind !== 'buy_x_get_y' || !count(deal.buy_qty) || !count(deal.get_qty)) {
        return null;
    }

    // Null is "free" (100%); an empty or invalid percent (NaN, 0 or less) is no share yet.
    const percent = deal.get_percent ?? 100;

    if (!Number.isFinite(percent) || percent <= 0) {
        return null;
    }

    return (deal.get_qty * percent) / (deal.buy_qty + deal.get_qty);
}

/**
 * Whether a Member could use the deal more than once on one order (V14): a stackable line-level Voucher, with more than
 * one use per Member (null for Unlimited).
 */
export function repeatable(limits: { kind: VoucherKind; stackable: boolean; uses_per_member: number | null }): boolean {
    return limits.stackable && isLineKind(limits.kind) && (limits.uses_per_member === null || limits.uses_per_member > 1);
}

/** The share of its units at or above which a repeatable deal is warned of, as v1.1 warns of a Percentage's. */
export const REPEAT_SHARE_WARNING = 40;

/**
 * The one warning the builder's Limits step shows of the cost, the most specific first (V14): `repeat-share`, a
 * repeatable Buy 1 Free 1 or Buy X Get Y at 40% or more off its units, with no total cap (a cap bounds it, as v1.1's
 * 40% warning shows only with no maximum); `repeat-cap`, any other repeatable line-level deal with no total cap; `unbounded`, Unlimited uses with no total cap (v1.1's). Null for none.
 */
export function limitsWarning(limits: {
    kind: VoucherKind;
    stackable: boolean;
    uses_per_member: number | null;
    cap_total: number | null;
    buy_qty?: number | null;
    get_qty?: number | null;
    get_percent?: number | null;
}): 'repeat-share' | 'repeat-cap' | 'unbounded' | null {
    const repeats = repeatable(limits);
    const share = dealShare(limits);

    if (repeats && limits.cap_total === null) {
        return share !== null && share >= REPEAT_SHARE_WARNING ? 'repeat-share' : 'repeat-cap';
    }

    return limits.uses_per_member === null && limits.cap_total === null ? 'unbounded' : null;
}

/** The prototype's Period choices, as the builder's Uses per member shows them. */
export function usesPeriodLabel(period: VoucherUsesPeriod): string {
    return { total: __('in total'), day: __('per day'), week: __('per week'), month: __('per month') }[period];
}

/** A Member's uses (HITL 31), e.g. "1 per day" or "Unlimited". */
export function usesText(terms: Pick<VoucherTerms, 'uses_per_member' | 'uses_period'>): string {
    return terms.uses_per_member === null ? __('Unlimited') : `${formatNumber(terms.uses_per_member)} ${usesPeriodLabel(terms.uses_period)}`;
}

/**
 * Who can use a Voucher, as v1.1's Review and terms read it (`reviewRows`): "All members", "Tiers: Gold, Platinum" or
 * "Segments: Lapsed"; null for tiers or Segments with none chosen yet.
 */
export function whoCanUseText(who: VoucherWhoCanUseNames): string | null {
    if (who.kind === 'all') {
        return __('All members');
    }

    if (who.names.length === 0) {
        return null;
    }

    return who.kind === 'tiers' ? __('Tiers: :names', { names: who.names.join(', ') }) : __('Segments: :names', { names: who.names.join(', ') });
}

/** Who can use it, as v1.1's Summary reads it (`whoText`): "All members", "Gold, Platinum members" or the Segments' names. */
export function whoCanUseShort(who: VoucherWhoCanUseNames): string | null {
    if (who.kind === 'all') {
        return __('All members');
    }

    if (who.names.length === 0) {
        return null;
    }

    return who.kind === 'tiers' ? __(':tiers members', { tiers: who.names.join(', ') }) : who.names.join(', ');
}

/** Why a Reward is not in the shop, if it is not: turned off, past its last day to redeem, or its Voucher ended or expired. */
export function rewardState(reward: Pick<RewardRow, 'active' | 'voucher' | 'tiers' | 'redeemUntil'>): string | null {
    if (!reward.active) {
        return __('Not offered');
    }

    if (rewardPastLastDay(reward, malaysianToday())) {
        return __('Last day to redeem passed');
    }

    if (reward.voucher.ended) {
        return __('Voucher ended');
    }

    if (reward.voucher.expired) {
        return __('Voucher expired');
    }

    if (reward.voucher.status === 'paused' || reward.voucher.status === 'draft') {
        return reward.voucher.status === 'paused' ? __('Voucher paused') : __('Voucher is a draft');
    }

    if (reward.voucher.soldOut) {
        return __('Sold out');
    }

    // Every Tier it names left the loyalty programme, so no Member can exchange it (13e, D9).
    return reward.tiers !== null && reward.tiers.every((tier) => tier.name === null) ? __('No current Tier') : null;
}

/**
 * Where a Reward is, in All Vouchers' words (`rewards-catalogue.html` shares its tabs and Status, HITL 46): its
 * Voucher's stage, Ended once its own last day to redeem has gone by (HITL 45), and Paused when staff turned the Reward off.
 */
/** Its own last day to redeem has gone by (HITL 45). */
export function rewardPastLastDay(reward: Pick<RewardRow, 'redeemUntil'>, today: string): boolean {
    return reward.redeemUntil !== null && reward.redeemUntil < today;
}

export function rewardStage(reward: Pick<RewardRow, 'active' | 'voucher' | 'redeemUntil'>, today: string): VoucherStage {
    const stage = rewardPastLastDay(reward, today) ? 'ended' : reward.voucher.stage;

    return stage !== 'ended' && stage !== 'draft' && !reward.active ? 'paused' : stage;
}

/** Who can exchange a Reward: every Member, or the names of its Tiers that the programme still has. */
export function rewardTiersText(tiers: RewardRow['tiers']): string {
    if (tiers === null) {
        return __('Every Member');
    }

    const names = tiers.flatMap((tier) => (tier.name === null ? [] : [tier.name]));

    return names.length === 0 ? __('No current Tier') : names.join(', ');
}
