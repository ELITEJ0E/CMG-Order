import { describe, expect, it } from 'vitest';
import { childMatch, navItems, railItems } from './navigation';

function activeChild(itemId: string, path: string): string | undefined {
    const children = navItems.find((item) => item.id === itemId)!.children!;
    const matches = children.map((child) => childMatch(path, child));
    const closest = Math.max(0, ...matches);

    return closest > 0 ? children[matches.indexOf(closest)].id : undefined;
}

describe('the rail lights the closest child', () => {
    it.each([
        ['outlets', '/outlets/growth', 'outlets-growth'],
        ['outlets', '/outlets/same-store-growth', 'outlets-growth'],
        ['outlets', '/outlets', 'outlets-all'],
        ['outlets', '/outlets/140001', 'outlets-all'],
        ['menu', '/menu/margin', 'menu-margin'],
        ['menu', '/menu/food-cost', 'menu-margin'],
        ['menu', '/menu/units-sold', 'menu-popularity'],
        ['menu', '/menu/item', 'menu-items'],
        ['loyalty', '/members', 'loyalty-members'],
        ['loyalty', '/members/active-members', 'loyalty-members'],
        ['loyalty', '/rewards', 'loyalty-rewards'],
        ['loyalty', '/rewards/reward-cost', 'loyalty-rewards'],
    ])('%s at %s lights %s', (item, path, child) => {
        expect(activeChild(item, path)).toBe(child);
    });

    it('lights none on a page of its own', () => {
        expect(activeChild('menu', '/menu')).toBeUndefined();
    });
});

describe('the rail with and without the CDP', () => {
    const loyalty = (cdp: boolean) =>
        railItems(cdp).find((item) => item.id === 'loyalty')!;

    it('opens Members and Rewards with the CDP', () => {
        expect(loyalty(true).href).toBe('/members');
        expect(loyalty(true).children?.map((child) => child.href)).toEqual([
            '/members',
            '/rewards',
        ]);
    });

    it("goes to Loyalty's unlock page without it, with no pages under it", () => {
        expect(loyalty(false).href).toBe('/loyalty');
        expect(loyalty(false).children).toBeUndefined();
        expect(loyalty(false).activePrefixes).toContain('/loyalty');
    });

    it('keeps every other row as it is', () => {
        expect(
            railItems(false).filter((item) => item.id !== 'loyalty'),
        ).toEqual(navItems.filter((item) => item.id !== 'loyalty'));
    });
});
