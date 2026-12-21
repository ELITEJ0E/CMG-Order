<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconBell, IconX } from '@tabler/icons-vue';
import { useEventListener } from '@vueuse/core';
import { nextTick, onBeforeUnmount, onMounted, useId, useTemplateRef, watch } from 'vue';
import { __ } from '@/i18n';
import { loadNotifications, moduleLabel, setNotificationsOpen, useNotifications } from '@/notifications';
import { rememberedLink } from '@/periodScope';

/**
 * The bell and the notifications (prototype v1.1 `wireBell`, `.notif-drawer`): a 28px ghost button with a red dot while
 * an alert is unread; it opens the alerts docked at the right of the window as their own island, 400px wide, the work
 * area narrowing beside them from 1128px (CdpShell) and no scrim. One flat list, newest first; opening it marks every
 * alert read. An alert opens its page and closes the panel; × and Esc close it, and leaving the page does.
 */
const { items, unread, loaded, open } = useNotifications();
const button = useTemplateRef<HTMLButtonElement>('button');
const panel = useTemplateRef<HTMLElement>('panel');
const headingId = useId();
const panelId = useId();

onMounted(() => void loadNotifications());

watch(open, async (now) => {
    if (now) {
        await nextTick();
        panel.value?.focus({ preventScroll: true });
    }
});

function close(focusBell = false): void {
    setNotificationsOpen(false);

    if (focusBell) {
        button.value?.focus({ preventScroll: true });
    }
}

// Esc closes it, unless it was pressed in a dialog over the page: that dialog closes alone.
useEventListener(document, 'keydown', (event: KeyboardEvent) => {
    const inDialog = event.target instanceof Element && event.target.closest('[role="dialog"], [role="alertdialog"]') !== null;

    if (event.key === 'Escape' && open.value && !inDialog) {
        close(panel.value?.contains(document.activeElement) ?? false);
    }
});

// A new page draws its own top bar, with the panel closed (the prototype's page load).
onBeforeUnmount(() => close());

/** The module and when, as one line: "Campaigns, 9 Dec 2026". */
function whenLine(module: Parameters<typeof moduleLabel>[0], when: string): string {
    return __(':module, :when', { module: moduleLabel(module), when });
}
</script>

<template>
    <button
        ref="button"
        type="button"
        class="bell-btn ml-1 grid size-7 shrink-0 place-items-center rounded-(--r-chip) text-(--ink2) transition-colors hover:bg-(--accent-soft) hover:text-(--ink) focus-visible:outline-2 focus-visible:outline-(--beely-blue)"
        :aria-label="unread ? __('Notifications, some unread') : __('Notifications')"
        :title="__('Notifications')"
        :aria-expanded="open"
        :aria-controls="panelId"
        data-test="notifications-button"
        @click="setNotificationsOpen(!open)"
    >
        <IconBell class="size-4" aria-hidden="true" />
        <span v-if="unread" class="bell-dot" aria-hidden="true" data-test="notifications-dot" />
    </button>

    <Teleport to="body">
        <aside
            v-if="open"
            :id="panelId"
            ref="panel"
            tabindex="-1"
            class="fixed top-(--pane-inset) right-(--pane-inset) bottom-(--pane-inset) z-40 flex w-[min(var(--w-panel),calc(100vw-2*var(--pane-inset)))] flex-col overflow-hidden rounded-(--r-pane) border border-(--line) bg-(--card-bg) shadow-(--sh-pane) outline-none"
            :aria-labelledby="headingId"
            data-test="notifications-panel"
        >
            <section class="tool-panel">
                <header class="tool-panel-head">
                    <h2 :id="headingId" class="tool-panel-title">{{ __('Notifications') }}</h2>
                    <button
                        type="button"
                        class="grid size-7 shrink-0 place-items-center rounded-(--r-chip) text-(--ink2) transition-colors hover:bg-(--accent-soft) hover:text-(--ink) focus-visible:outline-2 focus-visible:outline-(--beely-blue)"
                        :aria-label="__('Close :panel', { panel: __('Notifications') })"
                        :title="__('Close')"
                        data-test="notifications-close"
                        @click="close(true)"
                    >
                        <IconX class="size-4" aria-hidden="true" />
                    </button>
                </header>
                <div class="notif-body">
                    <template v-if="items.length > 0">
                        <Link v-for="item in items" :key="item.id" :href="rememberedLink(item.href)" class="notif-i" data-test="notification" @click="close()">
                            <span class="notif-r">
                                <b class="notif-t">{{ item.title }}</b>
                                <span class="notif-w">{{ whenLine(item.module, item.when) }}</span>
                            </span>
                            <span class="notif-l">{{ item.line }}</span>
                        </Link>
                    </template>
                    <p v-else-if="loaded" class="notif-empty" data-test="notifications-empty">{{ __('Nothing needs you right now.') }}</p>
                </div>
            </section>
        </aside>
    </Teleport>
</template>
