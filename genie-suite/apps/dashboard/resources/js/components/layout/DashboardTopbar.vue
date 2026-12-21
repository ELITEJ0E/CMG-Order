<script setup lang="ts">
import { useSidebar } from '@genie/ui/components/sidebar';
import { Link } from '@inertiajs/vue3';
import {
    IconChevronLeft,
    IconLayoutSidebar,
    IconMaximize,
    IconMinimize,
} from '@tabler/icons-vue';
import { useFullscreen } from '@vueuse/core';
import { computed } from 'vue';
import { __ } from '@/i18n';

/**
 * The top of the page's pane (hi-fi v0.1 `.u1-tb`): the rail toggle, full
 * screen, the page title and, at the right, the page's actions. It stays put
 * while the page under it scrolls.
 */
defineProps<{
    /** Already translated. */
    title: string;
    /** A quiet label after the title, such as "Outlet Details". Already translated. */
    subtitle?: string;
    /** Back to the page the person came from (`.u1-back`), with the filters. */
    backHref?: string;
}>();

defineSlots<{
    /** Controls after the title, such as Customise on My Dashboard. */
    start?: () => unknown;
    /** Controls at the right: the data status, the tools. */
    actions?: () => unknown;
}>();

const { toggleSidebar, isMobile, open } = useSidebar();

const railLabel = computed(() =>
    isMobile.value || !open.value ? __('Expand menu') : __('Collapse menu'),
);

/**
 * The whole app full screen, as drawn; no button where the browser cannot
 * (an iPhone). Esc leaves it too, and the icon follows.
 */
const fullscreen = useFullscreen();

const fullscreenLabel = computed(() =>
    fullscreen.isFullscreen.value ? __('Exit full screen') : __('Full screen'),
);

const iconButtonClass =
    'grid size-7 shrink-0 place-items-center rounded-(--r-chip) text-(--ink3) transition-colors hover:bg-(--accent-soft) hover:text-(--ink) focus-visible:outline-2 focus-visible:outline-(--beely-blue)';
</script>

<template>
    <div
        class="tb-bar flex h-(--h-topbar) shrink-0 items-center gap-2 border-b border-(--line) bg-(--card-bg) px-4 md:px-6"
    >
        <button
            type="button"
            :class="iconButtonClass"
            data-page-export-exclude
            :aria-label="railLabel"
            :title="railLabel"
            :aria-pressed="!isMobile && !open"
            @click="toggleSidebar"
        >
            <IconLayoutSidebar class="size-4" aria-hidden="true" />
        </button>
        <button
            v-if="fullscreen.isSupported.value"
            type="button"
            :class="iconButtonClass"
            data-page-export-exclude
            data-test="fullscreen"
            :aria-label="fullscreenLabel"
            :title="fullscreenLabel"
            :aria-pressed="fullscreen.isFullscreen.value"
            @click="fullscreen.toggle()"
        >
            <IconMinimize
                v-if="fullscreen.isFullscreen.value"
                class="size-4"
                aria-hidden="true"
            />
            <IconMaximize v-else class="size-4" aria-hidden="true" />
        </button>
        <span
            class="mx-2 h-4 w-px shrink-0 bg-(--line)"
            aria-hidden="true"
            data-page-export-exclude
        />
        <Link
            v-if="backHref"
            :href="backHref"
            class="grid size-7 shrink-0 place-items-center rounded-(--r-chip) border border-(--line) text-(--ink) transition-colors hover:bg-(--accent-soft) focus-visible:outline-2 focus-visible:outline-(--beely-blue)"
            data-page-export-exclude
            :aria-label="__('Back')"
            :title="__('Back')"
        >
            <IconChevronLeft class="size-4" aria-hidden="true" />
        </Link>

        <h1
            class="min-w-0 truncate text-[15px] leading-[1.5] font-semibold text-(--ink)"
        >
            {{ title }}
            <span
                v-if="subtitle"
                class="ml-2 text-[13px] font-medium text-(--ink3)"
                >{{ subtitle }}</span
            >
        </h1>
        <slot name="start" />

        <div class="top-actions ml-auto flex shrink-0 items-center gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>
