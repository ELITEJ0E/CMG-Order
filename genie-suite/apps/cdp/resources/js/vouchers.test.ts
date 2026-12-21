import { describe, expect, it } from 'vitest';
import { formatMoney, formatMoneyWhole } from '@/i18n';
import type { VoucherTerms } from '@/types/cdp';
import { voucherCost } from '@/voucherCost';
import { buildMissing, buildOffer, reviewRows } from '@/voucherReview';
import type { VoucherBuild } from '@/voucherReview';
import { dealItems, dealSet, dealShare, discountText, limitsWarning, repeatable, termsText, VOUCHER_TYPES, voucherTypeLabel, voucherTypeName, voucherTypeOf, walletTerms } from '@/vouchers';

/** The line-level Vouchers' words (V13b): v1.1 `voucher-builder.html` `benefitText`, `errList` step 0, `TYPES`. */
const terms: VoucherTerms = {
    kind: 'buy_1_free_1',
    discount_type: null,
    amount: null,
    percent: null,
    max_discount: null,
    min_spend: 0,
    valid_from: '2026-12-01',
    valid_until: '2026-12-31',
    outlet_ids: null,
    order_types: null,
    days: null,
    times: null,
    not_on_public_holidays: false,
    menu_item_ids: null,
    uses_per_member: null,
    uses_period: 'total',
    stackable: false,
    points_multiplier: null,
    who_can_use: 'all',
    tier_codes: null,
    segment_ids: null,
    deal_item_ids: ['ITM-1'],
    get_item_id: null,
    buy_qty: null,
    get_qty: null,
    get_percent: null,
    deal_price: null,
};

const names = { 'ITM-1': 'Iced Milo', 'ITM-2': 'Kaya Toast', 'ITM-3': 'Teh Tarik' };
const bxgy: Partial<VoucherTerms> = { kind: 'buy_x_get_y', deal_item_ids: ['ITM-1'], get_item_id: 'ITM-2', buy_qty: 2, get_qty: 1 };

const build = (changes: Partial<VoucherTerms>): VoucherBuild => ({
    name: 'Deal',
    terms: { ...terms, ...changes },
    timed: false,
    validity: { mode: 'fixed', days: null },
    who: { kind: 'all', names: [] },
    caps: { total: null, perMember: null, perOutletDaily: null },
    paused: false,
    distribution: 'catalogue',
    points: null,
    redemptionsPerMember: 1,
    redeemUntil: null,
    names: { items: names, outlets: {} },
});

describe("a line-level Voucher's offer", () => {
    it("reads v1.1's sentence for each type, its items by name, else by ID", () => {
        expect(discountText(terms, names)).toBe('Buy one Iced Milo, get one free');
        expect(discountText(terms)).toBe('Buy one ITM-1, get one free');
        expect(discountText({ ...terms, ...bxgy }, names)).toBe('Buy 2 × Iced Milo, get 1 × Kaya Toast free');
        expect(discountText({ ...terms, ...bxgy, get_percent: 50 }, names)).toBe('Buy 2 × Iced Milo, get 1 × Kaya Toast at 50% off');
        expect(discountText({ ...terms, kind: 'free_item', deal_item_ids: ['ITM-3'] }, names)).toBe('A free Teh Tarik');
        expect(discountText({ ...terms, kind: 'free_item', deal_item_ids: ['ITM-3'], min_spend: 3000 }, names)).toBe(`A free Teh Tarik with a subtotal of ${formatMoneyWhole(3000, 'MYR')} or more`);
        expect(discountText({ ...terms, kind: 'member_price', deal_price: 990 }, names)).toBe(`Iced Milo for ${formatMoney(990, 'MYR')}`);
        expect(discountText({ ...terms, kind: 'bundle', deal_item_ids: ['ITM-1', 'ITM-2'], deal_price: 1590 }, names)).toBe(`Iced Milo + Kaya Toast for ${formatMoney(1590, 'MYR')}`);
    });

    it("shows v1.1's ? for what is not set yet", () => {
        expect(discountText({ ...terms, deal_item_ids: null })).toBe('Buy one ?, get one free');
        expect(discountText({ ...terms, kind: 'bundle', deal_item_ids: null })).toBe('? for ?');
    });

    it('is whole once its items, quantities and price are', () => {
        expect(dealSet(terms)).toBe(true);
        expect(dealSet({ ...terms, deal_item_ids: [] })).toBe(false);
        expect(dealSet({ ...terms, ...bxgy })).toBe(true);
        expect(dealSet({ ...terms, ...bxgy, get_percent: Number.NaN })).toBe(false);
        expect(dealSet({ ...terms, ...bxgy, get_percent: 100 })).toBe(false);
        expect(dealSet({ ...terms, kind: 'member_price' })).toBe(false);
        expect(dealSet({ ...terms, kind: 'bundle', deal_price: 1590 })).toBe(false);
        expect(dealSet({ ...terms, kind: 'bundle', deal_item_ids: ['ITM-1', 'ITM-2'], deal_price: 1590 })).toBe(true);
    });

    it('names the items it is on, the item got last', () => {
        expect(dealItems({ deal_item_ids: ['ITM-1'], get_item_id: 'ITM-2' })).toEqual(['ITM-1', 'ITM-2']);
        expect(dealItems({ deal_item_ids: ['ITM-1'], get_item_id: 'ITM-1' })).toEqual(['ITM-1']);
    });

    it("keeps a Free item's Minimum Subtotal in its offer, not in the Wallet's terms or the terms line", () => {
        const free = { ...terms, kind: 'free_item' as const, min_spend: 3000 };

        expect(walletTerms(free, { mode: 'fixed', days: null })).toBe('Valid until 31 Dec 2026');
        expect(termsText(free)).toBe(`A free ITM-1 with a subtotal of ${formatMoneyWhole(3000, 'MYR')} or more · 1 Dec 2026 to 31 Dec 2026`);
    });
});

describe("a line-level Voucher's type", () => {
    it("is its own type, by v1.1's name, in All Vouchers' filter", () => {
        expect(voucherTypeOf({ kind: 'bundle', terms })).toBe('bundle');
        expect(voucherTypeLabel({ kind: 'buy_1_free_1', terms })).toBe('Buy 1 Free 1');
        expect(['buy_1_free_1', 'buy_x_get_y', 'free_item', 'member_price', 'bundle'].map((type) => voucherTypeName(type as never))).toEqual([
            'Buy 1 Free 1',
            'Buy X Get Y',
            'Free item',
            'Member price',
            'Bundle',
        ]);
        expect(VOUCHER_TYPES).toEqual(expect.arrayContaining(['buy_1_free_1', 'buy_x_get_y', 'free_item', 'member_price', 'bundle']));
    });
});

describe("a line-level Voucher's Offer step", () => {
    it("says what is missing in v1.1's words", () => {
        expect(buildMissing(build({ deal_item_ids: null }), 0)).toEqual({ deal_item_ids: 'Choose the item to buy.' });
        expect(buildMissing(build({ ...bxgy, deal_item_ids: null, get_item_id: null, buy_qty: 0, get_qty: Number.NaN, get_percent: Number.NaN }), 0)).toEqual({
            buy_qty: 'Enter a quantity of 1 or more.',
            deal_item_ids: 'Choose the item to buy.',
            get_qty: 'Enter a quantity of 1 or more.',
            get_item_id: 'Choose the item they get.',
            get_percent: 'Enter a discount between 1% and 99%.',
        });
        expect(buildMissing(build({ kind: 'free_item', deal_item_ids: null, min_spend: -100 }), 0)).toEqual({
            deal_item_ids: 'Choose the free item.',
            min_spend: 'Enter an amount of RM 0 or more.',
        });
        expect(buildMissing(build({ kind: 'member_price', deal_item_ids: null }), 0)).toEqual({ deal_item_ids: 'Choose an item.', deal_price: 'Enter a member price above RM 0.' });
        expect(buildMissing(build({ kind: 'bundle' }), 0)).toEqual({ deal_item_ids: 'Choose at least 2 items for a bundle.', deal_price: 'Enter a bundle price above RM 0.' });
    });

    it("reads back on Review as v1.1's \"{type}, {offer}\", with no Minimum Spend in Limits", () => {
        const rows = reviewRows(build({ kind: 'free_item', deal_item_ids: ['ITM-3'], min_spend: 3000 }));

        expect(rows.find((row) => row.key === 'Voucher Details')?.value).toBe(`Free item, A free Teh Tarik with a subtotal of ${formatMoneyWhole(3000, 'MYR')} or more`);
        expect(rows.find((row) => row.key === 'Limits')?.value).not.toContain('Min.');
        expect(rows.filter((row) => row.miss)).toEqual([]);
        expect(buildOffer(build({ kind: 'member_price' }))).toBeNull();
    });

    it('marks Voucher Details missing for a server error on a deal field', () => {
        const rows = reviewRows(build({ kind: 'free_item' }), { min_spend: 'Enter an amount of RM 0 or more.' });

        expect(rows.filter((row) => row.miss).map((row) => row.key)).toEqual(['Voucher Details']);
    });
});

describe("a line-level Voucher's Estimated Cost", () => {
    it("depends on the items' prices on the order, as there are no menu prices", () => {
        expect(voucherCost({ ...terms }, 100, names)).toEqual({ perUse: null, basis: 'One free Iced Milo: its price on the order sets it.', maxTotal: null });
        expect(voucherCost({ ...terms, ...bxgy, get_percent: 50 }, null, names)?.basis).toBe('1 × Kaya Toast at 50% off: their price on the order sets it.');
        expect(voucherCost({ ...terms, kind: 'member_price' }, null)).toBeNull();
    });
});

describe('a stackable deal used more than once on an order (V14)', () => {
    it('takes a share of its units: Buy 1 Free 1 half, Buy X Get Y its units got over all, at their percent off', () => {
        expect(dealShare({ kind: 'buy_1_free_1' })).toBe(50);
        expect(dealShare({ kind: 'buy_x_get_y', buy_qty: 2, get_qty: 1, get_percent: null })).toBeCloseTo(33.33, 2);
        expect(dealShare({ kind: 'buy_x_get_y', buy_qty: 1, get_qty: 1, get_percent: 50 })).toBe(25);
        expect(dealShare({ kind: 'buy_x_get_y', buy_qty: 2, get_qty: 3 })).toBe(60);
        expect(dealShare({ kind: 'buy_x_get_y', buy_qty: null, get_qty: 1 })).toBeNull();
        expect(dealShare({ kind: 'buy_x_get_y', buy_qty: 1.5, get_qty: 1 })).toBeNull();
        expect(dealShare({ kind: 'member_price' })).toBeNull();
        expect(dealShare({ kind: 'discount' })).toBeNull();
    });

    it('repeats when stackable, line-level, with more than one use per member', () => {
        expect(repeatable({ kind: 'buy_1_free_1', stackable: true, uses_per_member: null })).toBe(true);
        expect(repeatable({ kind: 'bundle', stackable: true, uses_per_member: 2 })).toBe(true);
        expect(repeatable({ kind: 'bundle', stackable: true, uses_per_member: 1 })).toBe(false);
        expect(repeatable({ kind: 'bundle', stackable: false, uses_per_member: null })).toBe(false);
        expect(repeatable({ kind: 'discount', stackable: true, uses_per_member: null })).toBe(false);
        expect(repeatable({ kind: 'cash', stackable: true, uses_per_member: null })).toBe(false);
    });

    it('warns once, the most specific first: a large share, then no total cap, then unlimited uses with no cap', () => {
        const b1f1 = { kind: 'buy_1_free_1' as const, stackable: true, uses_per_member: null, cap_total: null };

        expect(limitsWarning(b1f1)).toBe('repeat-share');
        // A total cap bounds it: no share warning (v1.1's 40% warning shows only with no maximum).
        expect(limitsWarning({ ...b1f1, cap_total: 500 })).toBeNull();
        expect(limitsWarning({ ...b1f1, uses_per_member: 1 })).toBeNull();
        expect(limitsWarning({ ...b1f1, stackable: false })).toBe('unbounded');
        // Buy 2 Get 1 is 33%: the no-cap warning, not the share one; unlimited uses and no cap are covered by it.
        expect(limitsWarning({ ...b1f1, kind: 'buy_x_get_y', buy_qty: 2, get_qty: 1, get_percent: null })).toBe('repeat-cap');
        expect(limitsWarning({ ...b1f1, kind: 'buy_x_get_y', buy_qty: 1, get_qty: 1, get_percent: 40 })).toBe('repeat-cap');
        expect(limitsWarning({ ...b1f1, kind: 'buy_x_get_y', buy_qty: 1, get_qty: 1, get_percent: 40, uses_per_member: 5 })).toBe('repeat-cap');
        expect(limitsWarning({ ...b1f1, kind: 'buy_x_get_y', buy_qty: 1, get_qty: 1, get_percent: 40, uses_per_member: 5, cap_total: 100 })).toBeNull();
        // An empty percent (NaN) is no share: no share warning while typing.
        expect(dealShare({ kind: 'buy_x_get_y', buy_qty: 1, get_qty: 1, get_percent: Number.NaN })).toBeNull();
        expect(limitsWarning({ ...b1f1, kind: 'buy_x_get_y', buy_qty: 1, get_qty: 1, get_percent: Number.NaN })).toBe('repeat-cap');
        expect(limitsWarning({ ...b1f1, kind: 'buy_x_get_y', buy_qty: 1, get_qty: 1, get_percent: 80 })).toBe('repeat-share');

        const memberPrice = { kind: 'member_price' as const, stackable: true, uses_per_member: null, cap_total: null };
        expect(limitsWarning(memberPrice)).toBe('repeat-cap');
        expect(limitsWarning({ ...memberPrice, kind: 'free_item' })).toBe('repeat-cap');
        expect(limitsWarning({ ...memberPrice, kind: 'bundle', uses_per_member: 3 })).toBe('repeat-cap');
        expect(limitsWarning({ ...memberPrice, cap_total: 1000 })).toBeNull();
        expect(limitsWarning({ ...memberPrice, uses_per_member: 1 })).toBe(null);

        // A whole-bill discount never repeats.
        expect(limitsWarning({ kind: 'discount', stackable: true, uses_per_member: null, cap_total: null })).toBe('unbounded');
        expect(limitsWarning({ kind: 'discount', stackable: true, uses_per_member: 2, cap_total: null })).toBeNull();
    });
});
