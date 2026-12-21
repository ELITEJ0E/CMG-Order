import type { Component } from 'vue';

export interface NavChild {
    id: string;
    label: string;
    href: string;
    /** Further paths that light this child, such as a list's detail pages. */
    activePaths?: string[];
}

export interface NavItem {
    id: string;
    label: string;
    icon: Component;
    href: string;
    disabled?: boolean;
    badge?: string;
    /** Further path prefixes that light this item, such as its detail pages. */
    activePrefixes?: string[];
    /** Pages listed under this item in the rail while it is active. */
    children?: NavChild[];
    /**
     * Part of the CDP: for a merchant without it, the row goes to
     * `lockedHref`, its unlock page, with no pages under it (`railItems`).
     */
    requiresCdp?: { lockedHref: string };
}
