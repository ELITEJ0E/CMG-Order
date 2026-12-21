import { IconHome, IconStar, IconUsers } from '@tabler/icons-vue';
import { describe, expect, it } from 'vitest';
import { periodLinks } from '@/components/shell/rail';
import type { RailGroup } from '@/components/shell/rail';

const groups: RailGroup[] = [
    { id: 'home', label: 'Home', icon: IconHome, href: '/', active: true },
    {
        id: 'members',
        label: 'Members',
        icon: IconUsers,
        pages: [
            { id: 'lifecycle', label: 'Member Trends', href: '/lifecycle', active: false },
            { id: 'members', label: 'All Members', href: '/members', active: false },
        ],
    },
    {
        id: 'loyalty',
        label: 'Loyalty Programme',
        icon: IconStar,
        pages: [
            {
                id: 'loyalty-analytics',
                label: 'Loyalty Performance',
                href: '/loyalty/analytics',
                active: false,
                subpages: [{ label: 'Points Used', href: '/loyalty/performance/points-used' }],
            },
            { id: 'loyalty-rules', label: 'Loyalty Rules', href: '/loyalty', active: false },
        ],
    },
];

describe('the side menu', () => {
    it('opens each period page, and the pages search finds under it, on the period the tab last showed', () => {
        const [home, members, loyalty] = periodLinks(groups, { period: '2026-09', compare: 'year' });

        expect(home.href).toBe('/?period=2026-09&compare=year');
        expect(members.pages?.map((page) => page.href)).toEqual(['/lifecycle?period=2026-09&compare=year', '/members']);
        expect(loyalty.pages?.[0].href).toBe('/loyalty/analytics?period=2026-09&compare=year');
        expect(loyalty.pages?.[0].subpages?.[0].href).toBe('/loyalty/performance/points-used?period=2026-09&compare=year');
        expect(loyalty.pages?.[1]).toEqual(groups[2].pages?.[1]);
    });

    it('opens them as they are with no period kept', () => {
        expect(periodLinks(groups, null)).toEqual(groups);
    });
});
