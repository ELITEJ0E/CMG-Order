import { shallowMount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import KpiCard from '@/components/page/KpiCard.vue';
import Performance from '@/pages/Referrals/Performance.vue';
import { setPage } from '@test/inertia';
import { paramsOf, PICKED_LAST_YEAR, pickedLastYear } from '@test/period';

const totals = { invites: 40, signedUp: 20, successful: 10, vouchersUsed: 5, sales: 120000 };
const series = { invites: [], signedUp: [], successful: [], vouchersUsed: [], sales: [] };

describe('Referral Performance over a period picked', () => {
    it('opens each figure\'s page over the whole period, and captions the change against last year\'s dates', () => {
        setPage({ url: '/referrals?period=2026-10-13..2026-10-23&compare=year&align=date' });
        const referrals = shallowMount(Performance, {
            props: {
                unavailable: false,
                asOf: '2026-11-02',
                firstOrderOn: '2024-01-01',
                period: pickedLastYear(),
                hasReferrals: true,
                rulesSaved: true,
                canEdit: true,
                performance: { now: totals, before: totals, series, top: [] },
            },
            global: { renderStubDefaultSlot: true },
        });

        const cards = referrals.findAllComponents(KpiCard);
        const steps = referrals.findAll('[data-test^="funnel-link-"]');

        expect(cards.length).toBeGreaterThan(0);
        expect(steps).toHaveLength(3);

        for (const card of cards) {
            expect(card.props('href')).toMatch(/^\/referrals\/performance\/[a-z-]+\?/);
            expect(paramsOf(card.props('href'))).toEqual(PICKED_LAST_YEAR);
            // 11 days picked against the same days last year: the caption names them.
            expect(card.props('against')).toBe('vs 13–23 Oct 2025');
        }

        expect(steps.map((step) => paramsOf(step.attributes('href')))).toEqual([PICKED_LAST_YEAR, PICKED_LAST_YEAR, PICKED_LAST_YEAR]);
    });
});
