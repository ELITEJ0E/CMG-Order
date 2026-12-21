<script setup lang="ts">
import { useStorage } from '@vueuse/core';
import { SidebarInset, SidebarProvider } from '../sidebar';
import AppSidebar from './AppSidebar.vue';
import AppTopbar from './AppTopbar.vue';
import type { AppNavItem, AppShellLabels, AppShellUser } from './index';

/**
 * The Genie app chrome: the dark rail with the nav and the user menu, the sticky topbar
 * and the content area. Attributes on AppShell land on the main region.
 */
defineOptions({ inheritAttrs: false });

withDefaults(
    defineProps<{
        /** The page title in the topbar, already translated. */
        title: string;
        /** A quiet label after the title, already translated. */
        subtitle?: string;
        navItems: AppNavItem[];
        secondaryNavItems?: AppNavItem[];
        user: AppShellUser;
        labels: AppShellLabels;
        /** Where signing out posts to. */
        logoutHref: string;
        /** The identity provider's account page; no "Manage account" item when omitted. */
        accountUrl?: string | null;
        /** 1680px instead of 1440px. */
        wideContent?: boolean;
        /** False for pages that lay out their own panes: no padding, and the content fills the height. */
        padded?: boolean;
    }>(),
    {
        padded: true,
    },
);

defineSlots<{
    default?: () => unknown;
    brand?: () => unknown;
    monogram?: () => unknown;
    filters?: () => unknown;
    actions?: () => unknown;
    'user-menu-items'?: () => unknown;
}>();

/** The rail is expanded by default (194px with labels). */
const sidebarOpen = useStorage('sidebar_state', true);
</script>

<template>
    <SidebarProvider v-model:open="sidebarOpen">
        <AppSidebar
            :nav-items="navItems"
            :secondary-nav-items="secondaryNavItems"
            :user="user"
            :labels="labels"
            :logout-href="logoutHref"
            :account-url="accountUrl"
        >
            <template #brand><slot name="brand" /></template>
            <template #monogram><slot name="monogram" /></template>
            <template v-if="$slots['user-menu-items']" #user-menu-items>
                <slot name="user-menu-items" />
            </template>
        </AppSidebar>

        <!-- min-w-0: a wide table scrolls in its own box rather than widening the page past the screen. -->
        <SidebarInset v-bind="$attrs" class="main-transition flex min-h-svh min-w-0 flex-col bg-background">
            <AppTopbar :title="title" :subtitle="subtitle" :toggle-sidebar-label="labels.toggleSidebar">
                <template v-if="$slots.filters" #filters>
                    <slot name="filters" />
                </template>
                <template #actions><slot name="actions" /></template>
            </AppTopbar>

            <div
                :class="[
                    'mx-auto flex w-full flex-col',
                    padded ? 'p-scale-md lg:p-scale-xl' : 'min-h-0 flex-1',
                    wideContent ? 'max-w-[1680px]' : 'max-w-[1440px]',
                ]"
            >
                <slot />
            </div>
        </SidebarInset>
    </SidebarProvider>
</template>
