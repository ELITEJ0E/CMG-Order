<script setup lang="ts">
import type { AppNavItem } from '@genie/ui/components/app-shell';
import { SidebarInset, SidebarProvider } from '@genie/ui/components/sidebar';
import { cn } from '@genie/ui/lib/utils';
import { useStorage } from '@vueuse/core';
import { computed } from 'vue';
import { useFiltersLoading } from '@/composables/useFiltersLoading';
import DashboardRail from './DashboardRail.vue';
import type { RailUser } from './DashboardRail.vue';
import DashboardTopbar from './DashboardTopbar.vue';

/**
 * The Dashboard's frame (hi-fi v0.1): the rail on the ink ground, and the page
 * in a rounded pane beside it. The pane keeps its top bar in place and scrolls
 * the page inside it. Under 768px the pane fills the screen, the window
 * scrolls, and the rail opens as a sheet.
 *
 * Attributes on DashboardShell land on the pane.
 *
 * While a filter change is slow to reply (`useFiltersLoading`, HITL 11) the
 * pane carries `data-filters-loading`: the cards dim and a thin bar runs
 * under the top bar, the old figures staying until the new ones arrive.
 */
defineOptions({ inheritAttrs: false });

const props = defineProps<{
    /** The page title in the top bar, already translated. */
    title: string;
    /** A quiet label after the title, already translated. */
    subtitle?: string;
    /** Back to the page this one sits under, shown before the title. */
    backHref?: string;
    navItems: AppNavItem[];
    user: RailUser;
    /** Where signing out posts to. */
    logoutHref: string;
    /** The identity provider's account page; no "Manage account" item when omitted. */
    accountUrl?: string | null;
    /** 1680px instead of 1440px. */
    wideContent?: boolean;
    /**
     * A pane is open in the `aside` slot. From 1128px the page's pane narrows
     * to leave room for it (--w-panel plus an inset each side); below, it
     * slides over.
     */
    asideOpen?: boolean;
    /** Show the rail as icons without changing the person's saved choice. */
    foldRail?: boolean;
}>();

defineSlots<{
    default?: () => unknown;
    /** The Tenant's logo. */
    logo?: () => unknown;
    /** Controls after the title. */
    'title-end'?: () => unknown;
    actions?: () => unknown;
    'user-menu-items'?: () => unknown;
    /** A pane beside the page's, such as a tool panel; it places itself. */
    aside?: () => unknown;
}>();

/** The rail is open by default; the person's choice is kept in the browser. */
const railSaved = useStorage('sidebar_state', true);
const railOpen = computed({
    get: () => railSaved.value && !props.foldRail,
    set: (open: boolean) => {
        railSaved.value = open;
    },
});

/** The rail's widths: 248px, or 72px as icons (56px rows and an 8px inset each side). */
const filtersLoading = useFiltersLoading();

const railWidths = {
    '--sidebar-width': 'var(--w-rail)',
    '--sidebar-width-icon': 'calc(var(--w-rail-icons) - 16px)',
};
</script>

<template>
    <SidebarProvider v-model:open="railOpen" :style="railWidths">
        <DashboardRail
            :nav-items="navItems"
            :user="user"
            :logout-href="logoutHref"
            :account-url="accountUrl"
        >
            <template #logo><slot name="logo" /></template>
            <template v-if="$slots['user-menu-items']" #user-menu-items>
                <slot name="user-menu-items" />
            </template>
        </DashboardRail>

        <!-- min-w-0: a wide table scrolls in its own box rather than widening the page past the screen. -->
        <SidebarInset
            v-bind="$attrs"
            :data-filters-loading="filtersLoading || undefined"
            :class="
                cn(
                    'min-h-svh min-w-0 bg-background',
                    'md:h-[calc(100svh-2*var(--pane-inset))] md:min-h-0 md:overflow-hidden md:border md:border-(--pane-line)',
                    'md:peer-data-[variant=inset]:m-(--pane-inset) md:peer-data-[variant=inset]:ml-0 md:peer-data-[variant=inset]:peer-data-[state=collapsed]:ml-0',
                    'md:peer-data-[variant=inset]:rounded-(--r-pane) md:peer-data-[variant=inset]:shadow-(--pane-shadow)',
                    'transition-[margin] duration-200 ease-linear',
                    asideOpen &&
                        'min-[1128px]:mr-[calc(var(--w-panel)+2*var(--pane-inset))]!',
                )
            "
        >
            <div class="relative max-md:sticky max-md:top-0 max-md:z-30">
                <DashboardTopbar
                    :title="title"
                    :subtitle="subtitle"
                    :back-href="backHref"
                >
                    <template v-if="$slots['title-end']" #start>
                        <slot name="title-end" />
                    </template>
                    <template #actions><slot name="actions" /></template>
                </DashboardTopbar>
                <div
                    v-if="filtersLoading"
                    class="page-progress"
                    aria-hidden="true"
                />
            </div>

            <div
                scroll-region
                :aria-busy="filtersLoading || undefined"
                class="flex min-h-0 flex-1 flex-col md:overflow-y-auto"
            >
                <div
                    :class="[
                        'mx-auto flex w-full flex-1 flex-col',
                        wideContent ? 'max-w-[1680px]' : 'max-w-[1440px]',
                    ]"
                >
                    <slot />
                </div>
            </div>
        </SidebarInset>

        <slot name="aside" />
    </SidebarProvider>
</template>
