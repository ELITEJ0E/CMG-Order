import { shallowMount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import KpiCard from '@/components/page/KpiCard.vue';
import Analytics from '@/pages/Loyalty/Analytics.vue';
import { setPage } from '@test/inertia';
import { paramsOf, PICKED_LAST_YEAR, pickedLastYear } from '@test/period';

const figures = { issued: [], used: [], expired: [], outstanding: [], liability: [] };

describe('Loyalty Performance over a period picked', () => {
    it('opens each figure\'s page, each Points In and Out row\'s and each tier\'s over the whole period, captioned against last year\'s dates', () => {
        setPage({ url: '/loyalty/analytics?period=2026-10-13..2026-10-23&compare=year&align=date' });
        const loyalty = shallowMount(Analytics, {
            props: {
                unavailable: false,
                asOf: '2026-11-02',
                firstOrderOn: '2024-01-01',
                period: pickedLastYear(),
                enabled: true,
                settingsHref: null,
                pointsActivity: true,
                terms: { pointsToCash: true, redemptionPoints: 100, redemptionUnit: 100, minimumPoints: 0 },
                points: {
                    series: figures,
                    now: { issued: 900, used: 300, expired: 50, adjusted: 0, opening: 1000, outstanding: 1550, liability: 1550 },
                    previous: figures,
                    was: { issued: 800, used: 250, expired: 40 },
                    before: { outstanding: 1400, liability: 1400 },
                },
                tiers: [{ key: 'GOLD', label: 'Gold', multiplierBp: 15000, members: 3, sales: 9000, points: 400 }],
            },
            global: { renderStubDefaultSlot: true },
        });

        const cards = loyalty.findAllComponents(KpiCard);
        const flows = loyalty.findAll('[data-test^="flow-link-"]');

        expect(cards).toHaveLength(5);
        expect(flows.length).toBeGreaterThan(0);

        for (const card of cards) {
            expect(card.props('href')).toMatch(/^\/loyalty\/performance\/[a-z-]+\?/);
            expect(paramsOf(card.props('href'))).toEqual(PICKED_LAST_YEAR);
            expect(card.props('against')).toBe('vs 13–23 Oct 2025');
        }

        for (const flow of flows) {
            expect(paramsOf(flow.attributes('href'))).toEqual(PICKED_LAST_YEAR);
        }

        const tier = loyalty.find('[data-test="tier-link-GOLD"]').attributes('href');

        expect(tier).toMatch(/^\/loyalty\/tiers\/GOLD\?/);
        expect(paramsOf(tier)).toEqual(PICKED_LAST_YEAR);
    });
});
