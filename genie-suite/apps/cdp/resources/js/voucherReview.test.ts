import { describe, expect, it } from 'vitest';
import { formatMoney } from '@/i18n';
import type { VoucherPromo, VoucherTerms } from '@/types/cdp';
import { buildMissing, buildOffer, distributionText, outletsText, reviewRows } from '@/voucherReview';
import type { VoucherBuild } from '@/voucherReview';
import {
    cleanCode,
    codeBatchLabel,
    codeInitials,
    codeKindLabel,
    everyOrderType,
    hoursText,
    orderTypesOf,
    promoSub,
    promoText,
    sampleCodes,
    suggestCode,
    timesBad,
    walletTerms,
    whenText,
    windowsText,
} from '@/vouchers';

const terms: VoucherTerms = {
    kind: 'discount',
    discount_type: 'amount',
    amount: 500,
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
    deal_item_ids: null,
    get_item_id: null,
    buy_qty: null,
    get_qty: null,
    get_percent: null,
    deal_price: null,
};

const build = (changes: Partial<VoucherBuild> = {}, termChanges: Partial<VoucherTerms> = {}): VoucherBuild => ({
    name: 'Tea Time',
    terms: { ...terms, ...termChanges },
    timed: false,
    validity: { mode: 'fixed', days: null },
    who: { kind: 'all', names: [] },
    caps: { total: null, perMember: null, perOutletDaily: null },
    paused: false,
    distribution: 'catalogue',
    points: null,
    redemptionsPerMember: 1,
    redeemUntil: null,
    ...changes,
});

describe('a Voucher set so far', () => {
    it('misses nothing once every step is set', () => {
        expect(reviewRows(build()).filter((row) => row.miss)).toEqual([]);
    });

    it('marks an unfinished draft row by row, each with its step', () => {
        const rows = reviewRows(build({ name: '', distribution: null }, { amount: null, valid_from: null, valid_until: null }));

        expect(rows.filter((row) => row.miss).map((row) => [row.key, row.step])).toEqual([
            ['Voucher Name', 0],
            ['Voucher Details', 0],
            ['Schedule', 2],
            ['Distribution', 4],
        ]);
    });

    it('needs points to redeem and at least 1 redemption per member for Redeem with Points', () => {
        expect(buildMissing(build({ distribution: 'points', points: null, redemptionsPerMember: 0 }), 4)).toEqual({
            points: 'Enter points to redeem.',
            redemptions_per_member: 'Enter at least 1 redemption per member.',
        });
        expect(buildMissing(build({ distribution: 'points', points: 300, redemptionsPerMember: null }), 4)).toEqual({});
    });

    it('needs at least one outlet under Choose Outlets, and reads the Outlets row as v1.1 does', () => {
        const none = build({}, { outlet_ids: [] });

        expect(buildMissing(none, 1)).toEqual({ outlet_ids: 'Choose at least one outlet, or switch to All outlets.' });
        expect(reviewRows(none).find((row) => row.key === 'Outlets')).toEqual({ key: 'Outlets', value: 'None', step: 1, miss: true });
        expect(buildMissing(build({}, { outlet_ids: null }), 1)).toEqual({});

        const names = { items: {}, outlets: { 'OUT-7': 'Bangsar' } };
        expect(reviewRows(build({ names }, { outlet_ids: ['OUT-7'] })).find((row) => row.key === 'Outlets')?.value).toBe('Bangsar');
        expect(outletsText(null)).toBe('All outlets');
        expect(outletsText(['OUT-12'])).toBe('OUT-12');
        expect(outletsText(['OUT-12', 'OUT-7'])).toBe('2 outlets');
    });

    it('needs at least one order type, as v1.1 does, and reads none kept (any) as every type', () => {
        const row = (orderTypes: VoucherTerms['order_types']) => reviewRows(build({}, { order_types: orderTypes })).find((each) => each.key === 'Order Types and Usable at');

        expect(buildMissing(build({}, { order_types: [] }), 1)).toEqual({ order_types: 'Choose at least one order type.' });
        expect(row([])).toEqual({ key: 'Order Types and Usable at', value: 'None on Mobile App', step: 1, miss: true });
        expect(buildMissing(build({}, { order_types: ['pickup'] }), 1)).toEqual({});
        expect(row(['dine_in', 'pickup'])?.value).toBe('Dine-in, Pickup on Mobile App');
        expect(buildMissing(build(), 1)).toEqual({});
        expect(row(null)).toEqual({ key: 'Order Types and Usable at', value: 'Dine-in, Pickup, Delivery on Mobile App', step: 1, miss: false });

        expect(everyOrderType(['delivery', 'dine_in', 'pickup'])).toBe(true);
        expect(everyOrderType(['dine_in', 'pickup'])).toBe(false);
        expect(orderTypesOf(null)).toBe('Dine-in, Pickup, Delivery');
        expect(orderTypesOf(['delivery'])).toBe('Delivery');
        expect(orderTypesOf([])).toBeNull();
    });

    it('names the items the offer is on where it knows them, else by ID', () => {
        const names = { items: { 'ITM-88': 'Nasi Lemak' }, outlets: {} };

        expect(buildOffer(build({ names }, { menu_item_ids: ['ITM-88', 'ITM-9'] }))).toBe(`${formatMoney(500, 'MYR')} off Nasi Lemak, ITM-9`);
        expect(buildOffer(build({ names }, { kind: 'bonus_points', discount_type: null, amount: null, points_multiplier: 200, menu_item_ids: ['ITM-88'] }))).toBe('×2 points on Nasi Lemak');
        expect(buildOffer(build({ names }, { kind: 'bonus_points', discount_type: null, amount: null, points_multiplier: 200 }))).toBe('×2 points on the order');
    });

    it('says how members get it, as v1.1 does', () => {
        expect(distributionText(build())).toBe('Save to catalogue');
        expect(distributionText(build({ distribution: 'points', points: 300, redemptionsPerMember: 1, redeemUntil: '2026-12-05' }))).toBe('Redeem with points (300 points, 1 per member, until 5 Dec 2026)');
        expect(distributionText(build({ distribution: 'points', points: 300, redemptionsPerMember: null }))).toBe('Redeem with points (300 points, unlimited per member)');
        expect(distributionText(build({ distribution: 'wallet' }))).toBe('Direct to wallet');
        expect(distributionText(build({ distribution: null }))).toBeNull();
    });

    it('needs no last day for a Direct to Wallet Voucher until paused, and says so on the Schedule row', () => {
        const untilPaused = build({ distribution: 'wallet', validity: { mode: 'until_paused', days: null } }, { valid_until: null });

        expect(buildMissing(untilPaused, 2)).toEqual({});
        expect(buildMissing(build({}, { valid_until: null }), 2)).toEqual({ valid_until: 'Choose the last day.' });
        expect(reviewRows(untilPaused).find((row) => row.key === 'Schedule')).toMatchObject({ value: 'From 1 Dec 2026, Until paused, Any time', miss: false });
    });

    it('says when it can be used as v1.1 does: days, times, midnight, all day and public holidays', () => {
        expect(windowsText(null)).toBe('all day');
        expect(windowsText([{ starts_at: '00:00', ends_at: '24:00' }])).toBe('all day');
        expect(windowsText([{ starts_at: '14:00', ends_at: '17:00' }, { starts_at: '18:30', ends_at: '24:00' }])).toBe('2pm–5pm and 6:30pm–midnight');
        expect(whenText({ days: null, times: null, not_on_public_holidays: false })).toBe('Any time');
        expect(whenText({ days: null, times: null, not_on_public_holidays: true })).toBe('Any time, not on public holidays');
        expect(whenText({ days: [1, 2, 3, 4, 5], times: [{ starts_at: '14:00', ends_at: '17:00' }], not_on_public_holidays: true })).toBe('Mon–Fri, 2pm–5pm, not on public holidays');
        expect(whenText({ days: [1, 2], times: null, not_on_public_holidays: false })).toBe('Mon, Tue, all day');
        expect(whenText({ days: [1, 2, 3, 4, 5, 6, 7], times: [{ starts_at: '00:00', ends_at: '11:00' }], not_on_public_holidays: false })).toBe('Every day, 12am–11am');
        expect(whenText({ days: null, times: [{ starts_at: '09:00', ends_at: '11:00' }], not_on_public_holidays: false })).toBe('Every day, 9am–11am');
    });

    it('leaves the public holidays out of the Wallet Preview, as v1.1 does', () => {
        const holidaysOff: VoucherTerms = { ...terms, days: [1, 2, 3, 4, 5], times: [{ starts_at: '14:00', ends_at: '17:00' }], not_on_public_holidays: true };

        expect(walletTerms(holidaysOff, { mode: 'fixed', days: null })).toBe(
            'Valid until 31 Dec 2026, Mon–Fri, 2pm–5pm',
        );
    });

    it('reads Set Days and Times with no day chosen as its times alone, and leaves unfinished days or times off the Wallet Preview, as v1.1 does', () => {
        const afternoon = [{ starts_at: '14:00', ends_at: '17:00' }];
        const fixed = { mode: 'fixed' as const, days: null };

        // A Voucher's no days are every day; the builder's none chosen yet are no days.
        expect(hoursText({ days: null, times: afternoon })).toBe('Every day, 2pm–5pm');
        expect(hoursText({ days: [], times: afternoon })).toBe('2pm–5pm');
        expect(whenText({ days: [], times: null, not_on_public_holidays: true })).toBe('all day, not on public holidays');
        expect(walletTerms({ ...terms, days: [], times: afternoon }, fixed)).toBe('Valid until 31 Dec 2026');
        expect(walletTerms({ ...terms, days: [1], times: [...afternoon, { starts_at: '16:00', ends_at: '18:00' }] }, fixed)).toBe('Valid until 31 Dec 2026');
        expect(walletTerms({ ...terms, days: null, times: afternoon }, fixed)).toBe('Valid until 31 Dec 2026, Every day, 2pm–5pm');
    });

    it('needs a day, and times that end after they start and do not overlap, for Set Days and Times', () => {
        const timed = (termChanges: Partial<VoucherTerms>) => buildMissing(build({ timed: true }, { days: [1, 2], ...termChanges }), 2);
        const message = "End time must be after start time, and times can't overlap.";

        expect(timed({ times: [{ starts_at: '14:00', ends_at: '17:00' }, { starts_at: '17:00', ends_at: '24:00' }] })).toEqual({});
        expect(timed({ days: null })).toEqual({ days: 'Choose at least one day.' });
        expect(timed({ times: [{ starts_at: '17:00', ends_at: '14:00' }] })).toEqual({ times: message });
        expect(timed({ times: [{ starts_at: '14:00', ends_at: '17:00' }, { starts_at: '16:00', ends_at: '18:00' }] })).toEqual({ times: message });
        expect(timesBad([{ starts_at: '19:00', ends_at: '21:00' }, { starts_at: '14:00', ends_at: '17:00' }])).toBe(false);
        expect(reviewRows(build({ timed: true }, { days: [1, 2], times: [{ starts_at: '14:00', ends_at: '17:00' }], not_on_public_holidays: true })).find((row) => row.key === 'Schedule')?.value).toBe(
            '1 Dec 2026 to 31 Dec 2026, Mon, Tue, 2pm–5pm, not on public holidays',
        );
    });
});

describe('a promo code Voucher (V12a, ADR-050)', () => {
    const promo = (changes: Partial<VoucherPromo> = {}): VoucherPromo => ({
        kind: 'shared',
        code: 'TEATIME50',
        count: 500,
        prefix: 'HH',
        suffix: null,
        who: 'any',
        ...changes,
    });

    it("checks a shared code's form and a unique batch's count, in v1.1's words", () => {
        const needs = (changes: Partial<VoucherPromo>) => buildMissing(build({ distribution: 'promo_code', promo: promo(changes) }), 4);

        expect(needs({})).toEqual({});
        expect(needs({ code: 'AB1' })).toEqual({ promo_code: 'Use 4 to 16 letters or numbers, no spaces.' });
        expect(needs({ code: null })).toEqual({ promo_code: 'Use 4 to 16 letters or numbers, no spaces.' });
        expect(needs({ code: 'ABCDEFGHIJKLMNOPQ' })).toEqual({ promo_code: 'Use 4 to 16 letters or numbers, no spaces.' });
        expect(needs({ kind: 'unique', code: null })).toEqual({});
        expect(needs({ kind: 'unique', count: 0 })).toEqual({ promo_count: 'Enter between 1 and 100,000 codes.' });
        expect(needs({ kind: 'unique', count: 100001 })).toEqual({ promo_count: 'Enter between 1 and 100,000 codes.' });
        expect(needs({ kind: 'unique', count: null })).toEqual({ promo_count: 'Enter between 1 and 100,000 codes.' });
    });

    it("reads in Review as v1.1's `distSummary`, and on the Summary rail as its `distParts`", () => {
        const review = (changes: Partial<VoucherPromo>) => reviewRows(build({ distribution: 'promo_code', promo: promo(changes) })).find((row) => row.key === 'Distribution');

        expect(review({})).toMatchObject({ value: 'Promo code (TEATIME50)', miss: false });
        expect(review({ kind: 'unique' })).toMatchObject({ value: 'Promo code (500 unique codes, e.g. HHRTDHQS)', miss: false });
        expect(review({ code: null })).toMatchObject({ value: 'Promo code', miss: true });
        expect(promoText({ kind: 'unique', code: null, count: 2000, prefix: 'HH', suffix: 'MY' }, 'HHK7M2QPMY')).toBe('Promo code (2,000 unique codes, e.g. HHK7M2QPMY)');
        expect(promoSub(promo())).toBe('TEATIME50');
        expect(promoSub(promo({ code: null }))).toBe('Code not set');
        expect(promoSub(promo({ kind: 'unique', count: 1500 }))).toBe('1,500 unique codes');
    });

    it("cleans codes as typed, suggests one from the name, and gives v1.1's example codes", () => {
        expect(cleanCode('tea time-50!')).toBe('TEATIME50');
        expect(codeInitials('Hungry House')).toBe('HH');
        expect(codeInitials(null)).toBe('');
        expect(suggestCode('Tea Time 50% Off', 'Hungry House')).toBe('TEATIME50OFF');
        expect(suggestCode('A very long voucher name indeed', 'Hungry House')).toBe('AVERYLONGVOU');
        expect(suggestCode('RM5', 'Hungry House')).toBe('HHMEMBER');
        expect(sampleCodes(3, 'hh', 'my')).toEqual(['HHRTDHQSMY', 'HHC6UPK3MY', 'HHXCRHXFMY']);
    });

    it("names a code batch as v1.1's Codes tab does", () => {
        expect(codeBatchLabel({ kind: 'shared', place: null, prefix: null, example: 'TEATIME50' })).toBe('TEATIME50');
        expect(codeBatchLabel({ kind: 'unique', place: null, prefix: 'HH', example: 'HHK7M2QPMY' })).toBe('First batch, e.g. HHK7M2QPMY');
        expect(codeBatchLabel({ kind: 'unique', place: 'instagram', prefix: 'HH', example: 'HHK7M2QP' })).toBe('HH (Instagram), e.g. HHK7M2QP');
        expect(codeBatchLabel({ kind: 'unique', place: 'tiktok', prefix: null, example: 'K7M2QP' })).toBe('TikTok, e.g. K7M2QP');
        expect(codeKindLabel('shared')).toBe('One code for all members');
        expect(codeKindLabel('unique')).toBe('Unique single-use codes');
    });
});
