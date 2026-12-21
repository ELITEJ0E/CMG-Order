<script setup lang="ts">
import { useSidebar } from '@genie/ui/components/sidebar';
import { offersExport } from '@genie/ui/lib/page-export';
import { Link, usePage } from '@inertiajs/vue3';
import { IconChevronLeft, IconLayoutSidebar, IconMaximize, IconMinimize } from '@tabler/icons-vue';
import { useFullscreen } from '@vueuse/core';
import { computed, watchEffect } from 'vue';
import { __ } from '@/i18n';
import { useNotifications } from '@/notifications';
import type { SearchPage } from '@/search';
import { nameStep, previousStep } from '@/trail';
import type { SharedProps } from '@/types/cdp';
import CdpDataStatus from './CdpDataStatus.vue';
import ExportButton from './ExportButton.vue';
import NotificationsBell from './NotificationsBell.vue';
import type { PageTrail } from './pageTrail';
import SearchPalette from './SearchPalette.vue';
import SetupButton from './SetupButton.vue';

/**
 * The top of the page's pane (the design system's top bar): the sidebar toggle, full screen, the page title and, at
 * the right (prototype v1.1 `.tb-r`), the page's actions, Search, the data status, the Setup Guide's icon, the bell and
 * Export, on a page that has something to export (`offersExport`) and that this person may export (`mayExport`, HITL 110:
 * a page listing Members' personal details needs Export Members). It stays put while the page under it scrolls.
 * Beside the open notifications, Search and the data status keep their icons only; under 560px the data status is left
 * out. In the page's export the title stays and the controls are left out (`data-page-export-exclude`).
 *
 * Back goes to the page the reader came from, as they left it (CDP hi-fi v1.0 `shell.js` `ensureBack`); opened cold, to
 * the page this one sits under. A page in the main menu has no Back.
 *
 * A record or a builder shows where it belongs in place of the title (prototype v1.1 `trailOf`): its list, linked, then
 * its kind with the kind's tile; a record's name follows once its header has scrolled away (`.tb-ent`). A builder's
 * trail is the page's heading; a record's heading is its own header's.
 */
const props = defineProps<{
    /** Already translated. */
    title: string;
    /** The page this one sits under: Back's way when the tab came to this page from nowhere. */
    backHref?: string;
    /** Back's words, when the page names where it goes back to; else the page before it in the trail names it. */
    backLabel?: string;
    trail?: PageTrail;
    /** The record's header has scrolled out of view, so its name shows here. */
    nameShown?: boolean;
    /** The menu's pages, for Search. */
    pages: SearchPage[];
}>();

defineSlots<{
    actions?: () => unknown;
}>();

const { toggleSidebar, isMobile, open } = useSidebar();

const railLabel = computed(() => (isMobile.value || !open.value ? __('Expand menu') : __('Collapse menu')));

/** The whole app full screen; no button where the browser cannot (an iPhone). Esc leaves it too. */
const fullscreen = useFullscreen();

const fullscreenLabel = computed(() => (fullscreen.isFullscreen.value ? __('Exit full screen') : __('Full screen')));

const page = usePage<SharedProps>();

const { open: notificationsOpen } = useNotifications();

// The page's title names it in the trail, for the Back of the page after it.
watchEffect(() => nameStep(page.url, props.title));

const previous = computed(() => previousStep(page.url));

const back = computed(() =>
    props.backHref === undefined
        ? null
        : {
              href: previous.value?.url ?? props.backHref,
              label: props.backLabel ?? (previous.value?.title ? __('Back to :page', { page: previous.value.title }) : __('Back')),
          },
);

const iconButton =
    'grid size-7 shrink-0 place-items-center rounded-(--r-chip) text-(--ink3) transition-colors hover:bg-(--accent-soft) hover:text-(--ink) focus-visible:outline-2 focus-visible:outline-(--beely-blue)';
</script>

<template>
    <div class="flex h-(--h-topbar) shrink-0 items-center gap-2 border-b border-(--line) bg-(--card-bg) px-4 md:px-6">
        <button type="button" :class="iconButton" :aria-label="railLabel" :title="railLabel" :aria-pressed="!isMobile && !open" data-page-export-exclude @click="toggleSidebar">
            <IconLayoutSidebar class="size-4" aria-hidden="true" />
        </button>
        <button
            v-if="fullscreen.isSupported.value"
            type="button"
            :class="iconButton"
            :aria-label="fullscreenLabel"
            :title="fullscreenLabel"
            :aria-pressed="fullscreen.isFullscreen.value"
            data-page-export-exclude
            @click="fullscreen.toggle()"
        >
            <IconMinimize v-if="fullscreen.isFullscreen.value" class="size-4" aria-hidden="true" />
            <IconMaximize v-else class="size-4" aria-hidden="true" />
        </button>
        <span class="mx-2 h-4 w-px shrink-0 bg-(--line)" aria-hidden="true" data-page-export-exclude />
        <Link
            v-if="back"
            :href="back.href"
            class="grid size-7 shrink-0 place-items-center rounded-(--r-chip) border border-(--line) text-(--ink) transition-colors hover:bg-(--accent-soft) focus-visible:outline-2 focus-visible:outline-(--beely-blue)"
            :aria-label="back.label"
            :title="back.label"
            data-page-export-exclude
            data-test="page-back"
        >
            <IconChevronLeft class="size-4" aria-hidden="true" />
        </Link>

        <component :is="trail.name === undefined ? 'h1' : 'div'" v-if="trail" class="tb-trail" data-test="page-trail">
            <Link :href="trail.href" class="tb-from" data-test="page-trail-list">{{ trail.list }}</Link>
            <span class="tb-sep" aria-hidden="true">/</span>
            <span class="tb-type" data-test="page-trail-kind">
                <span class="id-tile id-tile--trail" :class="`id-tile--${trail.tile}`" aria-hidden="true"><component :is="trail.icon" /></span>
                {{ trail.kind }}
            </span>
            <span v-if="trail.name !== undefined" class="tb-ent" :class="{ 'is-shown': nameShown }" aria-hidden="true" data-test="page-trail-name">{{ trail.name }}</span>
        </component>
        <h1 v-else class="min-w-0 truncate text-(length:--page-title-fs) leading-[1.5] font-semibold text-(--ink)" data-test="page-title">{{ title }}</h1>

        <div class="ml-auto flex shrink-0 items-center gap-2" data-page-export-exclude>
            <slot name="actions" />
            <SearchPalette :pages="pages" :compact="notificationsOpen" />
            <CdpDataStatus v-if="page.props.sync" :compact="notificationsOpen" class="max-[559px]:hidden" />
            <SetupButton />
            <NotificationsBell />
            <ExportButton v-if="offersExport && page.props.mayExport" :title="title" />
        </div>
    </div>
</template>
