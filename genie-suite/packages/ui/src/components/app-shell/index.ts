import type { Component } from 'vue';

export { default as AppShell } from './AppShell.vue';
export { default as AppSidebar } from './AppSidebar.vue';
export { default as AppTopbar } from './AppTopbar.vue';
export { default as NavUser } from './NavUser.vue';

/** One link in the rail. The app works out `href` and `active`; the shell has no routing logic. */
export interface AppNavItem {
    id: string;
    /** Already translated. */
    label: string;
    icon: Component;
    href: string;
    active: boolean;
    /** Already translated. Defaults to the label. */
    tooltip?: string;
    badge?: string;
    disabled?: boolean;
    /**
     * Already translated. Starts a section at this item, such as the CDP's
     * Understand: a divider and this caption over it, as in the midfi's rail.
     * The items after it belong to the section until the next one starts.
     */
    section?: string;
    /**
     * Makes the item a group, such as Operations' Performance and Fulfillment:
     * its heading opens and closes this list instead of loading `href`. The
     * list starts open while the item is active.
     */
    children?: AppNavChild[];
}

/** A page under a rail item; it shows as text only. */
export interface AppNavChild {
    id: string;
    /** Already translated. */
    label: string;
    href: string;
    active: boolean;
}

export interface AppShellUser {
    name: string;
    email?: string | null;
    avatar?: string | null;
    /** Derived from the name when omitted. */
    initials?: string | null;
    /** Shown under the name; the email is shown when there is no role. */
    role?: string | null;
}

/** Every string the shell shows or announces, already translated by the app. */
export interface AppShellLabels {
    /** The heading over the nav items; none when omitted. */
    menu?: string;
    collapseSidebar: string;
    expandSidebar: string;
    /** The mobile sidebar trigger and the rail's edge. */
    toggleSidebar: string;
    manageAccount: string;
    logOut: string;
    /** "Powered by", followed by "Genie" in the rail's footer. */
    poweredBy: string;
    /** Hover text on the "Powered by Genie" line; none when omitted. */
    poweredByTitle?: string;
}
