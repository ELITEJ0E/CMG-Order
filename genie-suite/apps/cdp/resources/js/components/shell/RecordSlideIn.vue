<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { IconChartPie, IconExternalLink, IconReceipt, IconRefresh, IconSpeakerphone, IconStar, IconTicket, IconUser, IconX } from '@tabler/icons-vue';
import { DialogClose, DialogContent, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui';
import type { Component } from 'vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue';
import type { IdTileKind } from '@/components/shell/pageTrail';
import { __ } from '@/i18n';
import { FRAME_NAME, embedUrl, opening, previewOf, readMessage, recordOf, recordPath, tellFrame, withPreview } from '@/records';
import type { RecordKind, RecordTarget } from '@/records';
import { showToast } from '@/toasts';

/**
 * The record slide-in (CDP hi-fi v1.0 `slidein.js` `recordSlide`; v1.1): the record's own page in a frame, 400 wide
 * over the dimmed page, under a 48px header with the record's tile and name, Open Full Page and Close. The page's URL
 * says which record is open (`preview`), so Back closes it and a reload opens it again. It is a modal dialog: Esc and
 * the backdrop close it, in the frame too, and focus goes back to the row it opened from. A change saved in it redraws
 * the page under it at once; its toast shows on the window, and a dialog in it covers the window (records.ts).
 */
const page = usePage();
const frame = useTemplateRef<HTMLIFrameElement>('frame');

const target = computed(() => previewOf(page.url));
const sameRecord = (a: RecordTarget | null, b: RecordTarget | null): boolean => a?.kind === b?.kind && a?.id === b?.id;

/** The record on screen: kept while the slide-in closes, so it does not empty. */
const shown = ref<RecordTarget | null>(target.value);
const open = ref(target.value !== null);
/** The frame's address, set as a record opens; a visit within the page in it leaves it. */
const src = ref<string | null>(null);
/** Where the page in the frame is now, as it last said. */
const at = ref<string | null>(null);
/** The record's name as its page heads it; the row's until then, or a skeleton. */
const title = ref<string | null>(null);
const loaded = ref(false);
/** The record's initials, a Member's, as its page gives them. */
const initials = ref<string | null>(null);
/** The frame covers the window while a dialog is up in it. */
const lifted = ref(false);
let opener: HTMLElement | null = null;

function show(next: RecordTarget): void {
    // The row it opened from, when it did; else (Back, a reload, a link in another record) the record's page.
    const from = opening.value && sameRecord(recordOf(opening.value.href), next) ? opening.value : null;

    if (from || !opener) {
        opener = from?.opener ?? (document.activeElement as HTMLElement | null);
    }

    opening.value = null;
    shown.value = next;
    title.value = from?.title ?? null;
    initials.value = null;
    lifted.value = false;
    at.value = from?.href ?? recordPath(next);
    loaded.value = false;
    src.value = embedUrl(at.value);
    open.value = true;
}

watch(
    target,
    (next, previous) => {
        if (next && !sameRecord(next, previous ?? null)) {
            show(next);
        } else if (!next && previous) {
            open.value = false;
        }
    },
    { immediate: true },
);

/** Each record's tile in the title bar, as its page draws it beside its name; a Member's is its initials. */
const TILES: Record<RecordKind, { kind: IdTileKind; icon: Component }> = {
    member: { kind: 'grey', icon: IconUser },
    order: { kind: 'grey', icon: IconReceipt },
    segment: { kind: 'seg', icon: IconChartPie },
    voucher: { kind: 'vch', icon: IconTicket },
    tier: { kind: 'tier', icon: IconStar },
    campaign: { kind: 'camp', icon: IconSpeakerphone },
    automation: { kind: 'auto', icon: IconRefresh },
};

const tile = computed(() => {
    const record = recordOf(at.value ?? '') ?? shown.value;

    return record ? TILES[record.kind] : null;
});

/** Open Full Page: where the page in the frame is now, less its frame-only `embed`. */
const fullPageHref = computed(() => {
    const url = new URL(at.value ?? '/', window.location.origin);
    url.searchParams.delete('embed');

    return url.pathname + url.search;
});

function close(): void {
    router.push({ url: withPreview(window.location.href, null), preserveState: true, preserveScroll: true });
}

/** After the slide-in has gone: focus back where it opened. */
function closed(): void {
    src.value = null;
    shown.value = null;
    lifted.value = false;

    const back = opener;
    opener = null;

    if (back?.isConnected) {
        void nextTick(() => back.focus({ preventScroll: true }));
    }
}

function onOpenChange(next: boolean): void {
    if (!next && open.value) {
        close();
    }
}

function onMessage(event: MessageEvent): void {
    const message = readMessage(event, frame.value);

    if (!message) {
        return;
    }

    if (message.type === 'page') {
        at.value = message.url;
        title.value = message.title || title.value;
        initials.value = message.initials;
        loaded.value = true;
    } else if (message.type === 'changed') {
        // The page behind shows the change at once (v1.1 `slidein.js` `changed` → `redraw`); the frame stays.
        router.reload();
    } else if (message.type === 'toast') {
        showToast(message.toast);
    } else if (message.type === 'lift') {
        lift(message.on);
    } else if (message.type === 'lift-ready') {
        lifted.value = true;
        void nextTick(() => tellFrame(frame.value, { type: 'lifted' }));
    } else if (message.type === 'close') {
        close();
    } else if (message.type === 'visit') {
        const next = recordOf(message.url);

        if (next) {
            // Another record: the slide-in moves to it, and Back moves it back.
            router.push({ url: withPreview(window.location.href, next), preserveState: true, preserveScroll: true });
        } else {
            open.value = false;
            router.visit(message.url);
        }
    }
}

/**
 * A dialog in the record asks to cover the window: the frame says where it sits, the record pins its page there and
 * says so (`lift-ready`), and the frame grows. Once the dialog has gone, the frame goes back.
 */
function lift(on: boolean): void {
    if (on) {
        const rect = frame.value?.getBoundingClientRect();

        if (rect) {
            tellFrame(frame.value, { type: 'lift-rect', left: rect.left, top: rect.top, width: rect.width, height: rect.height });
        }

        return;
    }

    lifted.value = false;
    void nextTick(() => tellFrame(frame.value, { type: 'unlifted' }));
}

let stopListening: (() => void) | null = null;

onMounted(() => {
    window.addEventListener('message', onMessage);
    // A change saved on the window while the record is open (its Undo, from the toast) reloads the record.
    stopListening = router.on('finish', ({ detail: { visit } }) => {
        if (open.value && visit.method !== 'get' && visit.completed) {
            tellFrame(frame.value, { type: 'reload' });
        }
    });
});
onBeforeUnmount(() => {
    window.removeEventListener('message', onMessage);
    stopListening?.();
});

/** Focus the slide-in itself on open, not Open Full Page: the frame's page is a Tab away. */
function focusSheet(event: Event): void {
    event.preventDefault();
    (event.target as HTMLElement | null)?.focus();
}

/** A toast's button (its Undo) is pressed on the window, outside the slide-in: it stays open. */
function keepForToasts(event: CustomEvent<{ originalEvent: Event }>): void {
    if ((event.detail.originalEvent.target as Element | null)?.closest?.('[data-sonner-toaster]')) {
        event.preventDefault();
    }
}

/** As the slide-in goes (after its animation): focus goes back to the row by hand, in `closed`. */
function onGone(event: Event): void {
    event.preventDefault();
    closed();
}
</script>

<template>
    <DialogRoot :open="open" @update:open="onOpenChange">
        <DialogPortal>
            <DialogOverlay class="rec-scrim" />
            <DialogContent
                class="rec-sheet"
                :aria-describedby="undefined"
                data-test="record-slide-in"
                @open-auto-focus="focusSheet"
                @close-auto-focus="onGone"
                @interact-outside="keepForToasts"
            >
                <header class="rec-head">
                    <span
                        v-if="tile && title !== null"
                        class="id-tile id-tile--head"
                        :class="`id-tile--${tile.kind}`"
                        aria-hidden="true"
                        data-test="record-slide-in-tile"
                    >
                        <template v-if="initials">{{ initials }}</template>
                        <component :is="tile.icon" v-else />
                    </span>
                    <DialogTitle class="rec-title" data-test="record-slide-in-title" :title="title ?? undefined">
                        <template v-if="title === null">
                            <span class="rec-skel rec-skel--title" aria-hidden="true" />
                            <span class="sr-only">{{ __('Loading') }}</span>
                        </template>
                        <template v-else>{{ title }}</template>
                    </DialogTitle>
                    <Link :href="fullPageHref" class="rec-ibtn" :title="__('Open Full Page')" :aria-label="__('Open Full Page')" data-test="record-full-page">
                        <IconExternalLink aria-hidden="true" />
                    </Link>
                    <DialogClose class="rec-ibtn" :title="__('Close')" :aria-label="title ? __('Close :name', { name: title }) : __('Close')" data-test="record-close">
                        <IconX aria-hidden="true" />
                    </DialogClose>
                </header>
                <div class="rec-body" :aria-busy="!loaded">
                    <iframe
                        v-if="src"
                        ref="frame"
                        :key="src"
                        :src="src"
                        :name="FRAME_NAME"
                        :title="title ?? __('Loading')"
                        class="rec-frame"
                        :class="{ 'is-loading': !loaded, 'is-lifted': lifted }"
                        data-test="record-frame"
                    />
                    <div v-if="!loaded" class="rec-loading" aria-hidden="true">
                        <span class="rec-skel rec-skel--line" />
                        <span class="rec-skel rec-skel--line rec-skel--short" />
                        <span class="rec-skel rec-skel--card" />
                        <span class="rec-skel rec-skel--card" />
                    </div>
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
