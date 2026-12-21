import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import ReadyCheck from '@/components/vouchers/ReadyCheck.vue';
import type { VoucherTerms } from '@/types/cdp';

const terms: VoucherTerms = {
    kind: 'discount',
    discount_type: 'amount',
    amount: 500,
    percent: null,
    max_discount: null,
    min_spend: 0,
    valid_from: '2026-12-20',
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

describe('ReadyCheck', () => {
    it("reads a promo code Voucher before its first day as v1.1's `notYet`: its code active from that day (ADR-050)", () => {
        const check = mount(ReadyCheck, {
            props: {
                voucher: { stage: { key: 'scheduled', startsOn: '2026-12-20', campaign: null }, terms, validity: { mode: 'fixed', days: null }, distribution: 'promo_code' },
                carriers: [],
            },
        });
        const start = check.get('[data-test="check-start"]');

        expect(check.text()).toContain('Launch Readiness');
        expect(start.classes()).toContain('psr-pos');
        expect(start.text()).toContain('Promo code scheduled');
        expect(start.text()).toMatch(/active from 20 Dec 2026/);
    });
});
