import { router } from '@inertiajs/vue3';
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import MemberOrders from '@/components/member/MemberOrders.vue';
import type { MemberOrderPage, MemberOrderRow } from '@/types/cdp';

function order(id: number, net: number): MemberOrderRow {
    return {
        id,
        order: `HH-${id}`,
        date: '2026-11-0' + id,
        completedAt: `2026-11-0${id}T12:00:00+08:00`,
        time: '12:00',
        dayPart: 'lunch',
        outlet: 'o1',
        channel: 'dine_in',
        orderType: 'dine_in',
        status: 'completed',
        payments: [],
        memberId: 'm1',
        memberCode: 'CUS-000001',
        tier: null,
        items: 1,
        gross: net,
        promotionDiscount: 0,
        voucherDiscount: 0,
        serviceCharge: null,
        tax: null,
        total: net,
        refunded: 0,
        net,
        points: net,
        pointsSpent: 0,
        pointsExpire: null,
        capturedOffline: false,
        currency: 'MYR',
        runningTotal: net,
        pointsExpired: false,
    };
}

function orders(sort: string, total = 2): MemberOrderPage {
    return { rows: total === 0 ? [] : [order(1, 30), order(2, 12)], page: 3, lastPage: 3, from: 21, to: 22, total, sort };
}

const names = { outlets: { o1: 'Bangsar' }, items: {}, categories: {} };

describe("a Member's Orders", () => {
    beforeEach(() => {
        window.history.replaceState({}, '', '/members/m1?tab=orders&orders=3');
    });

    it('sorts every order from a header: back to page one, the sort in the URL, the rest of the query kept', async () => {
        const card = mount(MemberOrders, { props: { orders: orders('-date'), names } });

        // Amount reads high to low first (a figure column), as v1.1 sorts it.
        await card.find('[data-test="sort-net"]').trigger('click');

        expect(router.get).toHaveBeenCalledWith('/members/m1', { tab: 'orders', orders: 1, orders_sort: '-net' }, expect.objectContaining({ only: ['orders', 'names'] }));
    });

    it('flips the column it is already sorted by', async () => {
        const card = mount(MemberOrders, { props: { orders: orders('-net'), names } });

        await card.find('[data-test="sort-net"]').trigger('click');

        expect(router.get).toHaveBeenCalledWith('/members/m1', expect.objectContaining({ orders_sort: 'net', orders: 1 }), expect.anything());
    });

    it.each([
        ['-date', 'newest first'],
        ['date', 'oldest first'],
        ['-net', 'by Amount, high to low'],
        ['outlet', 'by Outlet, low to high'],
    ])('describes the sort %s as "%s"', (sort, words) => {
        const card = mount(MemberOrders, { props: { orders: orders(sort), names } });

        expect(card.text()).toContain(`2 orders, all time, ${words}.`);
    });

    it('says No orders yet, with no table, for a Member who never ordered', () => {
        const card = mount(MemberOrders, { props: { orders: orders('-date', 0), names } });

        expect(card.find('[data-test="no-orders"]').exists()).toBe(true);
        expect(card.find('[data-test="sort-net"]').exists()).toBe(false);
    });
});
