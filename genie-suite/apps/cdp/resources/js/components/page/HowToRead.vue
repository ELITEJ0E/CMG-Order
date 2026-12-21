<script setup lang="ts">
import { IconX } from '@tabler/icons-vue';
import { useEventListener } from '@vueuse/core';
import { computed, nextTick, onBeforeUnmount, useTemplateRef, watch } from 'vue';
import { openGuide, usePanelBeside } from '@/how-to-read';
import { __ } from '@/i18n';

/**
 * A card's How to read guide (CDP hi-fi v1.0 `SHELL.howTo`, "How to Read the Recency Distribution"), in the design
 * system's tool panel (the Dashboard's ToolPanelHost and ToolPanelFrame): a pane of its own at the window's right, its
 * head as high as the top bar with the title and Close, its body scrolling. From 1128px it sits beside the page's
 * pane, which narrows for it, and the page stays usable; below, it slides over a scrim. Esc closes it, and the focus
 * goes back where it was. Its card's `HowToButton` opens it.
 */
const props = defineProps<{
    /** The guide's key, shared with its button. */
    id: string;
    title: string;
}>();

defineSlots<{ default?: () => unknown }>();

const open = computed(() => openGuide.value === props.id);
const beside = usePanelBeside();
const panel = useTemplateRef<HTMLElement>('panel');
let from: HTMLElement | null = null;

function close() {
    if (open.value) {
        openGuide.value = null;
    }
}

watch(open, async (now) => {
    if (now) {
        from = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        await nextTick();
        panel.value?.focus({ preventScroll: true });
        panel.value?.querySelector('.how-body')?.scrollTo({ top: 0 });
    } else if (from?.isConnected) {
        from.focus({ preventScroll: true });
        from = null;
    }
});

// Esc closes the guide, unless it was pressed in a dialog over the page: that dialog closes alone.
useEventListener(document, 'keydown', (event: KeyboardEvent) => {
    const inDialog = event.target instanceof Element && event.target.closest('[role="dialog"], [role="alertdialog"]') !== null;

    if (event.key === 'Escape' && open.value && !inDialog) {
        close();
    }
});

// Leaving the page closes its guide.
onBeforeUnmount(close);
</script>

<template>
    <Teleport to="body">
        <template v-if="open">
            <div v-if="!beside" class="fixed inset-0 z-40 bg-[rgba(17,17,24,0.45)]" aria-hidden="true" @click="close" />
            <aside
                ref="panel"
                tabindex="-1"
                class="fixed top-(--pane-inset) right-(--pane-inset) bottom-(--pane-inset) z-50 flex w-[min(var(--w-panel),calc(100vw-2*var(--pane-inset)))] flex-col overflow-hidden rounded-(--r-pane) border border-(--line) bg-(--card-bg) shadow-(--sh-pane) outline-none"
                :aria-label="title"
                data-test="how-to-read"
            >
                <section class="tool-panel">
                    <header class="tool-panel-head">
                        <h2 class="tool-panel-title">{{ title }}</h2>
                        <button
                            type="button"
                            class="grid size-7 shrink-0 place-items-center rounded-(--r-chip) text-(--ink3) transition-colors hover:bg-(--accent-soft) hover:text-(--ink) focus-visible:outline-2 focus-visible:outline-(--beely-blue)"
                            :aria-label="__('Close :panel', { panel: title })"
                            :title="__('Close')"
                            data-test="how-to-read-close"
                            @click="close"
                        >
                            <IconX class="size-4" aria-hidden="true" />
                        </button>
                    </header>
                    <div class="how-body">
                        <slot />
                    </div>
                </section>
            </aside>
        </template>
    </Teleport>
</template>
