<script setup lang="ts">
import { SidebarInset, SidebarProvider } from '@genie/ui/components/sidebar';
import { usePage } from '@inertiajs/vue3';
import { useStorage } from '@vueuse/core';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue';
import { openGuide } from '@/how-to-read';
import { useNotifications } from '@/notifications';
import { searchPages } from '@/search';
import CdpRail from './CdpRail.vue';
import CdpTopbar from './CdpTopbar.vue';
import { holdTableHeaders } from './heldHeaders';
import type { PageTrail } from './pageTrail';
import type { RailGroup, RailUser } from './rail';

/**
 * The CDP's frame, as the design system draws it (the Dashboard's shell, hi-fi v1.2; CDP hi-fi v1.0): the sidebar on
 * the ink ground, and the page in a rounded pane beside it. The pane keeps its top bar in place and scrolls the
 * page inside it. Under 768px the pane fills the screen, the window scrolls, and the sidebar opens as a sheet. From
 * 1128px an open How to read guide or the notifications sit beside the pane, which narrows for them (the Dashboard's
 * tool panel).
 */
const props = defineProps<{
    /** The page title in the top bar, already translated. */
    title: string;
    /** Back to the page this one sits under, shown before the title. */
    backHref?: string;
    /** Back's words, when the page names where it goes back to. */
    backLabel?: string;
    /** A record's or a builder's place, shown in place of the title. */
    trail?: PageTrail;
    groups: RailGroup[];
    /** Pinned above the person's menu, as the prototype's Settings. */
    footerGroups: RailGroup[];
    user: RailUser;
    /** Where signing out posts to. */
    logoutHref: string;
    /** The identity provider's account page. */
    accountUrl?: string | null;
}>();

defineSlots<{
    default?: () => unknown;
    /** Controls at the right of the top bar. */
    actions?: () => unknown;
    'user-menu-items'?: () => unknown;
}>();

/** The sidebar is open by default; the person's choice is kept in the browser. */
const railOpen = useStorage('sidebar_state', true);

/** 248px, or 72px as icons (56px rows and an 8px inset each side). */
const railWidths = {
    '--sidebar-width': 'var(--w-rail)',
    '--sidebar-width-icon': 'calc(var(--w-rail-icons) - 16px)',
};

/** Search finds the menu's pages, Settings' among them. */
const pages = computed(() => searchPages([...props.groups, ...props.footerGroups]));

/**
 * A docked panel at the right, How to read or the notifications (one at a time): from 1128px the pane narrows beside
 * it. Charts and tables that fit their card hear that the work area changed width once the margin has moved (v1.1
 * `wireBell`).
 */
const { open: notificationsOpen } = useNotifications();
const docked = computed(() => openGuide.value !== null || notificationsOpen.value);
let resized: number | undefined;

watch(docked, () => {
    window.clearTimeout(resized);
    resized = window.setTimeout(() => window.dispatchEvent(new Event('resize')), 220);
});

/** A long table's headings stay in view as the page scrolls (heldHeaders.ts). */
const region = useTemplateRef<HTMLElement>('region');
let release: (() => void) | null = null;

/**
 * A record's name joins the top bar's trail once the record's header has gone above the top bar (prototype v1.1
 * `ehWatch`). Watched against the window, less the top bar: from 768px the pane's scroll region clips the header as it
 * leaves, and on a phone the window scrolls under the top bar.
 */
const headerGone = ref(false);
let headerWatch: IntersectionObserver | null = null;
const page = usePage();

function watchHeader(): void {
    headerWatch?.disconnect();
    headerWatch = null;
    headerGone.value = false;
    const header = props.trail?.name !== undefined ? region.value?.querySelector('.record-head, .page-head') : null;

    if (!header || typeof IntersectionObserver === 'undefined') {
        return;
    }

    const topbar = document.querySelector('[data-pinned-bar]')?.getBoundingClientRect().bottom ?? 0;
    headerWatch = new IntersectionObserver(
        (entries) => {
            const entry = entries[entries.length - 1];
            headerGone.value = !entry.isIntersecting && entry.boundingClientRect.top < (entry.rootBounds?.top ?? 0);
        },
        { rootMargin: `-${Math.round(topbar)}px 0px 0px 0px` },
    );
    headerWatch.observe(header);
}

watch(
    () => [page.url, props.trail?.name !== undefined],
    () => void nextTick(watchHeader),
);

onMounted(() => {
    release = region.value ? holdTableHeaders(region.value) : null;
    watchHeader();
});
onBeforeUnmount(() => {
    release?.();
    headerWatch?.disconnect();
    window.clearTimeout(resized);
});
</script>

<template>
    <SidebarProvider v-model:open="railOpen" :style="railWidths">
        <CdpRail :groups="groups" :footer-groups="footerGroups" :user="user" :logout-href="logoutHref" :account-url="accountUrl">
            <template v-if="$slots['user-menu-items']" #user-menu-items>
                <slot name="user-menu-items" />
            </template>
        </CdpRail>

        <!-- min-w-0: a wide table scrolls in its own box rather than widening the page past the screen. The pane is what
             Export captures (`data-page-export-root`): the title and the page, the top bar's controls left out. -->
        <SidebarInset
            data-page-export-root
            :class="[
                'min-h-svh min-w-0 bg-(--ground)',
                'md:h-[calc(100svh-2*var(--pane-inset))] md:min-h-0 md:overflow-hidden md:border md:border-(--pane-line)',
                'md:peer-data-[variant=inset]:m-(--pane-inset) md:peer-data-[variant=inset]:ml-0 md:peer-data-[variant=inset]:peer-data-[state=collapsed]:ml-0',
                'md:peer-data-[variant=inset]:rounded-(--r-pane) md:peer-data-[variant=inset]:shadow-(--pane-shadow)',
                'transition-[margin] duration-200 ease-linear',
                docked && 'min-[1128px]:mr-[calc(var(--w-panel)+2*var(--pane-inset))]!',
            ]"
        >
            <div class="max-md:sticky max-md:top-0 max-md:z-30" data-pinned-bar>
                <CdpTopbar :title="title" :back-href="backHref" :back-label="backLabel" :trail="trail" :name-shown="headerGone" :pages="pages">
                    <template #actions><slot name="actions" /></template>
                </CdpTopbar>
            </div>

            <div ref="region" scroll-region class="flex min-h-0 flex-1 flex-col md:overflow-y-auto">
                <div class="mx-auto flex w-full max-w-[1440px] flex-1 flex-col">
                    <slot />
                </div>
            </div>
        </SidebarInset>
    </SidebarProvider>
</template>
