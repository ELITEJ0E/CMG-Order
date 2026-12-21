import {
    IconAward,
    IconChartLine,
    IconGauge,
    IconLayoutDashboard,
    IconMapPin,
    IconToolsKitchen2,
} from '@tabler/icons-vue';
import type { NavChild, NavItem } from '@/types/navigation';

/**
 * The rail (hi-fi v0.1): pages, some with their own pages under them. A row
 * with pages under it only opens and closes them (HITL 21 a); its `href` is
 * where its own path lands (/outlets is All Outlets, /menu All Items,
 * Loyalty's is Members).
 */
export const navItems: NavItem[] = [
    {
        id: 'overview',
        label: 'My Dashboard',
        icon: IconLayoutDashboard,
        href: '/',
    },
    {
        id: 'sales',
        label: 'Sales',
        icon: IconChartLine,
        href: '/sales',
    },
    {
        id: 'operations',
        label: 'Operations',
        icon: IconGauge,
        href: '/operations',
        activePrefixes: ['/operations'],
        children: [
            {
                id: 'operations-performance',
                label: 'Performance',
                href: '/operations',
            },
            {
                id: 'operations-fulfillment',
                label: 'Fulfilment',
                href: '/operations/fulfillment',
            },
        ],
    },
    {
        id: 'outlets',
        label: 'Outlets',
        icon: IconMapPin,
        href: '/outlets',
        activePrefixes: ['/outlets', '/outlet'],
        children: [
            {
                id: 'outlets-growth',
                label: 'Growth',
                href: '/outlets/growth',
                activePaths: [
                    '/outlets/same-store-growth',
                    '/outlets/sales-per-outlet',
                    '/outlets/new-outlet-performance',
                ],
            },
            {
                id: 'outlets-all',
                label: 'All Outlets',
                href: '/outlets',
                // An outlet's own page, /outlets/{id}.
                activePaths: ['/outlets'],
            },
        ],
    },
    {
        id: 'menu',
        label: 'Menu',
        icon: IconToolsKitchen2,
        href: '/menu/items',
        activePrefixes: ['/menu', '/products'],
        children: [
            {
                id: 'menu-margin',
                label: 'Margin',
                href: '/menu/margin',
                activePaths: [
                    '/menu/food-cost',
                    '/menu/average-selling-price',
                    '/menu/recipe-cost-per-unit',
                ],
            },
            {
                id: 'menu-popularity',
                label: 'Popularity',
                href: '/menu/popularity',
                activePaths: ['/menu/units-sold', '/menu/top-10-items-share'],
            },
            {
                id: 'menu-items',
                label: 'All Items',
                href: '/menu/items',
                // An item's own page.
                activePaths: ['/menu/item'],
            },
        ],
    },
    {
        id: 'loyalty',
        label: 'Loyalty',
        icon: IconAward,
        href: '/members',
        activePrefixes: ['/members', '/rewards', '/loyalty'],
        // Without the CDP: Loyalty's unlock page (hi-fi v1.2 `#unlock`, HITL 36).
        requiresCdp: { lockedHref: '/loyalty' },
        children: [
            {
                id: 'loyalty-members',
                label: 'Members',
                href: '/members',
                // The Members measure pages, /members/{measure}.
                activePaths: ['/members'],
            },
            {
                id: 'loyalty-rewards',
                label: 'Rewards',
                href: '/rewards',
                // The Rewards measure pages, /rewards/{measure}.
                activePaths: ['/rewards'],
            },
        ],
    },
];

/**
 * The rail's rows for a merchant with or without the CDP: a CDP row they
 * don't have goes to its unlock page, with no pages under it.
 */
export function railItems(cdp: boolean): NavItem[] {
    return navItems.map((item) =>
        item.requiresCdp && !cdp
            ? {
                  ...item,
                  href: item.requiresCdp.lockedHref,
                  children: undefined,
              }
            : item,
    );
}

/** Topbar titles for pages that do not name themselves (record pages name themselves through their layout props). */
const pageTitles: Record<string, string> = {
    '/': 'My Dashboard',
    '/sales': 'Sales',
    '/operations': 'Operations',
    '/operations/fulfillment': 'Fulfilment',
    '/outlets': 'All Outlets',
    '/menu/items': 'All Items',
    '/members': 'Members',
    '/rewards': 'Rewards',
    '/loyalty': 'Loyalty',
    '/inventory': 'Inventory',
};

export function pageTitleForPath(path: string): string {
    return pageTitles[path] ?? '';
}

/**
 * How closely a rail child matches the path: the length of its page or of
 * the longest of its further paths the path is within, or 0. Of an item's
 * children, only the closest lights, so /outlets/growth lights Growth and
 * not All Outlets, whose further paths take every /outlets/{id}.
 */
export function childMatch(path: string, child: NavChild): number {
    return Math.max(
        path === child.href ? child.href.length : 0,
        ...(child.activePaths ?? [])
            .filter((base) => pathWithin(path, base))
            .map((base) => base.length),
    );
}

/** True when the path is the given path or one of the pages under it. */
export function pathWithin(path: string, base: string): boolean {
    return path === base || path.startsWith(`${base}/`);
}
