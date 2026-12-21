import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { computed, reactive } from 'vue';
import { BUILDER_MESSAGE } from '@/campaignBuilder';
import type { BuilderVoucher, MessageContext } from '@/campaignBuilder';
import OfferStep from '@/components/campaigns/builder/OfferStep.vue';

/** The Offer step in a builder offering these Vouchers, with this one picked, on a Campaign or an Automation. */
function offerStep(vouchers: BuilderVoucher[], picked: number | null, on: { kind: 'campaign' | 'automation'; trigger?: string } = { kind: 'campaign' }) {
    const plan = reactive({ voucher_id: picked, ...(on.trigger ? { trigger: on.trigger } : {}) });
    const context = {
        plan,
        page: { outlets: [] },
        error: () => undefined,
        vouchers: computed(() => vouchers),
        handoff: () => ({ from: on.kind, field: 'voucher', tab: 'Tabc1' }),
        pickVoucher: () => undefined,
    } as unknown as MessageContext;

    return mount(OfferStep, { props: { kind: on.kind }, global: { provide: { [BUILDER_MESSAGE as symbol]: context }, stubs: { Dropdown: true, HoverTip: true } } });
}

const monthEnd: BuilderVoucher = { id: 1, name: 'Birthday treat', type: 'amount', validity: 'month_end', validDays: 21 };

describe('OfferStep', () => {
    it("says a month-end Voucher lasts to the end of the month, or of the birthday month on a birthday Automation (ADR-041 §5)", () => {
        expect(offerStep([monthEnd], 1).get('[data-test="voucher-hint"]').text()).toBe('Amount off, valid to the end of the month.');
        expect(offerStep([monthEnd], 1, { kind: 'automation', trigger: 'lapsed' }).get('[data-test="voucher-hint"]').text()).toBe('Amount off, valid to the end of the month.');
        expect(offerStep([monthEnd], 1, { kind: 'automation', trigger: 'birthday' }).get('[data-test="voucher-hint"]').text()).toBe(
            'Amount off, valid to the end of the birthday month.',
        );
    });

    it('counts the days of any other Voucher', () => {
        const days: BuilderVoucher = { id: 2, name: 'RM5 off', type: 'amount', validity: 'days', validDays: 14 };

        expect(offerStep([days], 2).get('[data-test="voucher-hint"]').text()).toBe('Amount off, valid 14 days.');
    });

    it('with no Voucher to give, says to create one or resume a paused one', () => {
        const step = offerStep([], null);

        expect(step.find('[data-test="voucher-hint"]').exists()).toBe(false);
        expect(step.text()).toContain('No voucher can be given right now: create one, or resume a paused one.');
    });
});
