<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    IconChevronLeft,
    IconChevronRight,
    IconRefresh,
} from '@tabler/icons-vue';
import {
    onClickOutside,
    useEventListener,
    useResizeObserver,
} from '@vueuse/core';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import BeelyMark from '@/components/ask/BeelyMark.vue';
import GenerateBriefDialog from '@/components/dashboard/GenerateBriefDialog.vue';
import { useToolPanel } from '@/composables/useToolPanel';
import { __ } from '@/i18n';
import { briefTimeText } from '@/lib/brief-quote';
import type { BriefAttachmentDraft } from '@/lib/brief-quote';
import { dayMonthText, dayText, momentText } from '@/lib/date-text';
import type {
    DailyBriefData,
    DailyBriefDemoData,
    DailyBriefItemData,
} from '@/types/generated/Brief';

/**
 * Today's Brief (Today's Brief + Ask Beely Guidelines v1.0, §2): the Tenant's
 * latest Daily Business Brief, written ahead by the AI Engine. A headline,
 * then as many one-line items as fit, most urgent first; "Show N more"
 * expands the card in place, rising over the cards below. Ask Beely, or an
 * item, opens Ask Beely with the brief or that item quoted in its compose box
 * and a question ready to edit or send (§2.3); nothing is sent until the
 * person sends it. Until a brief is written, a line says one will be.
 *
 * With the demo on (`demo`, ai_engine.daily_brief.demo), a pill on the
 * card's top edge pages back through the Tenant's last five briefs (the
 * latest, Live, then `demo.earlier`) and, on the Live brief, Generate opens a
 * dialog to have the AI Engine write one now, from a closing date picked
 * there. The pill sits outside the card's own
 * layout, so the card looks as it will without it.
 */
const props = defineProps<{
    brief: DailyBriefData | null;
    demo: DailyBriefDemoData | null;
}>();

/** An item's line height (14px text, 20px lines). */
const ITEM_LINE = 20;
/** How often a brief being written is checked on. */
const WRITING_POLL_MS = 3000;

const { ask } = useToolPanel();

function closingDay(brief: DailyBriefData): Date {
    return new Date(`${brief.closingDate}T00:00:00`);
}

/* The demo's carousel: the Live brief first, then the ones before it. */
const slides = computed(() => [
    { id: 'live', label: __('Live'), brief: props.brief },
    ...(props.demo?.earlier ?? []).map((brief) => ({
        id: `brief-${brief.id}`,
        label: dayMonthText(closingDay(brief)),
        brief,
    })),
]);
const slideIndex = ref(0);
const slide = computed(
    () => slides.value[Math.min(slideIndex.value, slides.value.length - 1)],
);
const current = computed(() => slide.value.brief);
const onLive = computed(() => slide.value.id === 'live');

const written = computed(() =>
    current.value === null ? null : new Date(current.value.writtenAt),
);
const meta = computed(() =>
    written.value === null ? '' : briefTimeText(written.value),
);
const metaTitle = computed(() =>
    current.value === null || written.value === null
        ? ''
        : __('Written :moment, from :day', {
              moment: momentText(written.value),
              day: dayText(closingDay(current.value)),
          }),
);

function step(by: number) {
    const count = slides.value.length;
    slideIndex.value = (slideIndex.value + by + count) % count;
}

/*
 * Whole lines only: the items that fit in the space the tile leaves under the
 * headline, the rest behind "Show N more". Where the card sizes to its
 * content instead (a phone: the list doesn't grow, hifi.css), every item
 * shows; measuring that list would only measure the items already shown.
 */
const slot = ref<HTMLElement | null>(null);
const list = ref<HTMLElement | null>(null);
const fit = ref(Number.POSITIVE_INFINITY);
const expanded = ref(false);

useResizeObserver(list, ([entry]) => {
    if (expanded.value) {
        return;
    }

    fit.value =
        getComputedStyle(entry.target).flexGrow === '0'
            ? Number.POSITIVE_INFINITY
            : Math.max(
                  0,
                  Math.floor((entry.contentRect.height + 0.5) / ITEM_LINE),
              );
});

const items = computed(() => current.value?.items ?? []);
const shown = computed(() =>
    expanded.value ? items.value : items.value.slice(0, fit.value),
);
const hidden = computed(() => items.value.length - shown.value.length);

function collapse() {
    expanded.value = false;
}

watch(slideIndex, collapse);
onClickOutside(slot, collapse);
useEventListener(document, 'keydown', (event: KeyboardEvent) => {
    if (event.key === 'Escape' && expanded.value) {
        collapse();
    }
});

/*
 * Ask Beely: the brief or one item into the compose box, quoted and attached,
 * for the person to send.
 */
function attachment(
    shown: DailyBriefData,
    text: string,
    itemId: number | null,
): BriefAttachmentDraft {
    return {
        briefId: shown.id,
        itemId,
        writtenAt: shown.writtenAt,
        text,
    };
}

function askAboutBrief() {
    if (current.value === null) {
        ask(__("Brief me on today's trading so far."));

        return;
    }

    ask(
        __(
            'Is this worth acting on, where is it coming from, and what should I check first?',
        ),
        attachment(current.value, current.value.headline, null),
    );
}

function askAboutItem(item: DailyBriefItemData) {
    if (current.value === null) {
        return;
    }

    ask(
        __("What's behind this, and what should I check first?"),
        attachment(current.value, item.text, item.id),
    );
}

/*
 * Demo: Generate opens the dialog that has the AI Engine write the Tenant's
 * brief now, then the card waits for it on the Live brief.
 */
const generateOpen = ref(false);
const writing = computed(() => props.demo?.writing === true);
const failed = computed(() => !writing.value && !!props.demo?.error);
let pollTimer: number | undefined;

function reloadBrief() {
    router.reload({ only: ['brief', 'briefDemo'] });
}

watch(
    () => props.demo?.writing === true,
    (isWriting) => {
        window.clearInterval(pollTimer);

        if (isWriting) {
            pollTimer = window.setInterval(reloadBrief, WRITING_POLL_MS);
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => window.clearInterval(pollTimer));

function showLive() {
    slideIndex.value = 0;
}
</script>

<template>
    <div ref="slot" class="brief-slot">
        <div
            v-if="demo !== null"
            class="brief-demo"
            role="group"
            :aria-label="__('Demo briefs')"
        >
            <span class="brief-demo-tag">{{ __('Demo') }}</span>
            <!--
                On Live. Before the arrows: the pill is pinned by its right
                edge, so the arrows stay put as it comes and goes. One
                button: a failed run turns it into Retry, the error on hover.
            -->
            <button
                v-if="onLive"
                type="button"
                class="brief-demo-generate"
                :class="{ 'brief-demo-generate--failed': failed }"
                :disabled="writing"
                :title="failed ? demo.error! : undefined"
                :aria-description="
                    failed
                        ? __('Last run failed: :error', {
                              error: demo.error!,
                          })
                        : undefined
                "
                @click="generateOpen = true"
            >
                <IconRefresh
                    :size="13"
                    :class="{ 'brief-demo-spin': writing }"
                />
                {{
                    writing
                        ? __('Writing…')
                        : failed
                          ? __('Retry')
                          : __('Generate')
                }}
            </button>
            <button
                type="button"
                class="brief-demo-step"
                :aria-label="__('Previous brief')"
                @click="step(-1)"
            >
                <IconChevronLeft :size="14" />
            </button>
            <!-- As wide as the longest label, so the arrows stay put. -->
            <span class="brief-demo-label">
                <span
                    v-for="(each, index) in slides"
                    :key="each.id"
                    class="brief-demo-name brief-demo-name--sizer"
                    aria-hidden="true"
                >
                    <span
                        v-if="each.id === 'live'"
                        class="live-pulse"
                        aria-hidden="true"
                        ><i
                    /></span>
                    {{ each.label }}
                    <span class="brief-demo-count"
                        >{{ index + 1 }}/{{ slides.length }}</span
                    >
                </span>
                <span class="brief-demo-name" aria-live="polite">
                    <span v-if="onLive" class="live-pulse" aria-hidden="true"
                        ><i
                    /></span>
                    {{ slide.label }}
                    <span class="brief-demo-count"
                        >{{ slideIndex + 1 }}/{{ slides.length }}</span
                    >
                </span>
            </span>
            <button
                type="button"
                class="brief-demo-step"
                :aria-label="__('Next brief')"
                @click="step(1)"
            >
                <IconChevronRight :size="14" />
            </button>
        </div>

        <section
            class="brief"
            :class="{ 'brief--expanded': expanded }"
            :aria-label="__('Today\'s Brief')"
        >
            <header class="brief-head">
                <BeelyMark :size="24" />
                <h3 class="brief-title">{{ __("Today's Brief") }}</h3>
                <span v-if="current" class="brief-meta" :title="metaTitle">{{
                    meta
                }}</span>
            </header>

            <div v-if="current" class="brief-body">
                <p class="brief-headline">{{ current.headline }}</p>
                <ul v-if="items.length > 0" ref="list" class="brief-items">
                    <li v-for="item in shown" :key="item.id">
                        <button
                            type="button"
                            class="brief-item"
                            :title="item.text"
                            @click="askAboutItem(item)"
                        >
                            <span
                                class="brief-dot"
                                :class="`brief-dot--${item.status.toLowerCase()}`"
                                role="img"
                                :aria-label="__(item.status)"
                            />
                            <span class="brief-item-text">{{ item.text }}</span>
                        </button>
                    </li>
                </ul>
            </div>
            <p v-else class="brief-text brief-text--quiet">
                {{
                    __(
                        "Beely will write a brief on today's trading here after each Sync.",
                    )
                }}
            </p>

            <footer class="brief-foot">
                <button
                    v-if="hidden > 0 || expanded"
                    type="button"
                    class="brief-more"
                    :aria-expanded="expanded"
                    @click="expanded = !expanded"
                >
                    {{
                        expanded
                            ? __('Show Less')
                            : __('Show :count more', { count: hidden })
                    }}
                </button>
                <button type="button" class="brief-ask" @click="askAboutBrief">
                    {{ __('Ask Beely') }}
                </button>
            </footer>
        </section>

        <GenerateBriefDialog
            v-if="demo !== null"
            v-model:open="generateOpen"
            :closing-date="demo.closingDate"
            @started="showLive"
        />
    </div>
</template>
