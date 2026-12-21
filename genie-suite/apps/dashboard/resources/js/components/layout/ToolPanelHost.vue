<script setup lang="ts">
import { cn } from '@genie/ui/lib/utils';
import { useEventListener } from '@vueuse/core';
import AskBeelyIcon from '@/components/ask/AskBeelyIcon.vue';
import AskBeelyPanel from '@/components/ask/AskBeelyPanel.vue';
import NotificationsPanel from '@/components/layout/NotificationsPanel.vue';
import { useToolPanel } from '@/composables/useToolPanel';
import { __ } from '@/i18n';

/**
 * The open tool panel, a pane of its own at the right of the window. From
 * 1128px it sits beside the main pane, which DashboardShell narrows for it, and the
 * page stays usable; below, it slides over a scrim, and under 861px Ask Beely
 * fills the screen. It is not a dialog: the page under it keeps working.
 */
const { active, beside, open, close } = useToolPanel();

// Esc closes the panel, unless it was pressed in a dialog over it (a slide-in
// opened from Ask Beely, the New Chat question): that dialog closes alone.
useEventListener(document, 'keydown', (event: KeyboardEvent) => {
    const inDialog =
        event.target instanceof Element &&
        event.target.closest('[role="dialog"], [role="alertdialog"]') !== null;

    if (
        event.key === 'Escape' &&
        active.value !== null &&
        !beside.value &&
        !inDialog
    ) {
        close();
    }
});
</script>

<template>
    <template v-if="active !== null">
        <div
            v-if="!beside"
            data-page-export-exclude
            class="fixed inset-0 z-40 bg-[rgba(17,17,24,0.45)]"
            aria-hidden="true"
            @click="close"
        />
        <aside
            data-page-export-exclude
            :class="
                cn(
                    'fixed top-(--pane-inset) right-(--pane-inset) bottom-(--pane-inset) z-50 flex w-[min(var(--w-panel),calc(100vw-48px-var(--pane-inset)))] flex-col overflow-hidden rounded-(--r-pane) border border-border bg-background shadow-(--sh-pane)',
                    active === 'ask' &&
                        'max-[861px]:inset-0 max-[861px]:w-full max-[861px]:rounded-none max-[861px]:border-0',
                )
            "
        >
            <AskBeelyPanel v-if="active === 'ask'" @close="close" />
            <NotificationsPanel v-else @close="close" />
        </aside>
    </template>

    <!-- Under 861px the top bar's Ask Beely floats at the window's foot, as hi-fi v1.2's `.u1-dd.ask > summary`. -->
    <button
        v-else
        type="button"
        data-page-export-exclude
        class="fixed right-[calc(16px+env(safe-area-inset-right,0px))] bottom-[calc(16px+env(safe-area-inset-bottom,0px))] z-40 flex size-14 items-center justify-center rounded-full border border-(--line) bg-(--card-bg) shadow-(--el-float) min-[861px]:hidden"
        :aria-label="__('Ask Beely')"
        @click="open('ask')"
    >
        <AskBeelyIcon />
    </button>
</template>
