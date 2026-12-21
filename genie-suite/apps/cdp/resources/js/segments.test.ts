import { describe, expect, it } from 'vitest';
import { orderChannelLabel } from '@/loyalty';
import { salesChannelLabel } from '@/segments';

describe("an order channel's name", () => {
    const added = {
        qr: 'BYOD',
        kiosk: 'Kiosk',
        grabfood: 'GrabFood',
        shopeefood: 'ShopeeFood',
        foodpanda: 'FoodPanda',
    };

    it.each(Object.entries(added))('names %s %s, on Orders and on Loyalty', (channel, name) => {
        expect(salesChannelLabel(channel)).toBe(name);
        expect(orderChannelLabel(channel)).toBe(name);
    });

    it("keeps the programme's own channels as each page names them", () => {
        expect(['pos', 'mini_program', 'app'].map(salesChannelLabel)).toEqual(['POS', 'Mini program', 'App']);
        expect(['pos', 'mini_program', 'app'].map(orderChannelLabel)).toEqual(['POS', 'Mini Program', 'Mobile App']);
    });

    it('shows a channel it does not know as it is', () => {
        expect(salesChannelLabel('beep')).toBe('beep');
        expect(orderChannelLabel('beep')).toBe('beep');
    });
});
