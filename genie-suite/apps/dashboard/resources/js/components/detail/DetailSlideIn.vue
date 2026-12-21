<script setup lang="ts">
import { Sheet, SheetTitle } from '@genie/ui/components/sheet';
import { TopbarTip } from '@genie/ui/components/topbar';
import { Link, router, usePage } from '@inertiajs/vue3';
import { IconExternalLink, IconX } from '@tabler/icons-vue';
import {
    DialogClose,
    DialogContent,
    DialogOverlay,
    DialogPortal,
} from 'reka-ui';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import DetailSkeleton from '@/components/detail/DetailSkeleton.vue';
import ItemSummary from '@/components/detail/ItemSummary.vue';
import OutletSummary from '@/components/detail/OutletSummary.vue';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { previewName, useDetailPreview } from '@/composables/useDetailPreview';
import { __ } from '@/i18n';
import { previewTarget, withPreview } from '@/lib/detail-preview';
import type { DetailTarget } from '@/lib/detail-preview';
import { show as itemShow } from '@/routes/menu/item';
import { show as outletShow } from '@/routes/outlet';
import type { DetailPreview } from '@/types/detail';

/**
 * The detail slide-in (hi-fi v1.2 `.u1-side`): an outlet's or an item's core
 * content over the page, from the right, with Open Full Page and Close. It
 * is a modal dialog: focus stays in it, Esc and the backdrop close it. What
 * it shows is the URL's `preview`, under the page's own filters. It opens on
 * the click, with a skeleton, and fills in when the visit for it returns.
 */
const page = usePage();
const { preview, close } = useDetailPreview();
const { filters, href } = useDashboardFilters();

/** The slide-in a visit is fetching, and that visit's URL. */
const opening = ref<{ target: DetailTarget; url: string } | null>(null);

const stopListening = [
    router.on('start', ({ detail: { visit } }) => {
        const target =
            visit.only.length === 1 && visit.only[0] === 'preview'
                ? previewTarget(visit.url.pathname + visit.url.search)
                : null;

        opening.value = target ? { target, url: visit.url.href } : null;
    }),
    router.on('finish', ({ detail: { visit } }) => {
        if (opening.value?.url === visit.url.href) {
            opening.value = null;
        }
    }),
];

onBeforeUnmount(() => stopListening.forEach((stop) => stop()));

/** The preview on screen: kept while the slide-in closes, so it does not empty. */
const shown = ref<DetailPreview | null>(preview.value);
const open = ref(preview.value !== null);

watch([preview, opening], ([next, pending]) => {
    open.value = next !== null || pending !== null;

    if (next) {
        shown.value = next;
    }
});

/** What is loading, until the preview it names arrives. */
const loading = computed(() => {
    const target = opening.value?.target;
    const current = preview.value;

    return target &&
        !(current?.kind === target.kind && current.key === target.key)
        ? target
        : null;
});

/**
 * The outlet's or item's name. While its figures load, the name the row it
 * opened from showed; null when none did (Back to a preview, a typed URL),
 * and a skeleton stands in.
 */
const title = computed<string | null>(() => {
    if (loading.value) {
        return previewName(loading.value) ?? null;
    }

    return shown.value?.kind === 'outlet'
        ? shown.value.outlet.name
        : (shown.value?.item.name ?? '');
});

const fullPageHref = computed(() => {
    const current = loading.value ?? shown.value;

    if (!current) {
        return '#';
    }

    return href(
        current.kind === 'outlet'
            ? outletShow.url({ query: { id: current.key } })
            : itemShow.url({ query: { code: current.key } }),
    );
});

/** The page under the slide-in, filtered to the outlet, with the slide-in shut. */
const filterHref = computed(() =>
    !loading.value && shown.value?.kind === 'outlet'
        ? href(withPreview(page.url, null), { outlets: [shown.value.key] })
        : undefined,
);

/**
 * Focus the slide-in itself on open, not its first control: a focused Open
 * Full Page would show its tooltip, and the first Esc would only close that.
 */
function focusSheet(event: Event) {
    event.preventDefault();
    (event.target as HTMLElement | null)?.focus();
}

function onOpenChange(next: boolean) {
    if (!next && open.value) {
        open.value = false;
        close();
    }
}
</script>

<template>
    <Sheet :open="open" @update:open="onOpenChange">
        <DialogPortal>
            <DialogOverlay class="detail-scrim" />
            <DialogContent
                class="detail-sheet"
                :aria-describedby="undefined"
                @open-auto-focus="focusSheet"
            >
                <header class="detail-head">
                    <SheetTitle class="detail-title">
                        <template v-if="title === null">
                            <span class="skel skel--title" aria-hidden="true" />
                            <span class="sr-only">{{ __('Loading') }}</span>
                        </template>
                        <template v-else>{{ title }}</template>
                    </SheetTitle>
                    <TopbarTip :text="__('Open Full Page')">
                        <Link
                            :href="fullPageHref"
                            class="tb-ibtn"
                            :aria-label="__('Open Full Page')"
                        >
                            <IconExternalLink
                                class="size-4"
                                aria-hidden="true"
                            />
                        </Link>
                    </TopbarTip>
                    <TopbarTip :text="__('Close')">
                        <DialogClose
                            class="tb-ibtn"
                            :aria-label="
                                title
                                    ? __('Close :name', { name: title })
                                    : __('Close')
                            "
                        >
                            <IconX class="size-4" aria-hidden="true" />
                        </DialogClose>
                    </TopbarTip>
                </header>
                <div v-if="loading" class="detail-sheet-body" aria-busy="true">
                    <DetailSkeleton :kind="loading.kind" />
                </div>
                <div v-else-if="shown && filters" class="detail-sheet-body">
                    <OutletSummary
                        v-if="shown.kind === 'outlet'"
                        :outlet="shown.outlet"
                        :metrics="shown.metrics"
                        :channel-mix="shown.channelMix"
                        :filters="filters"
                        :filter-href="filterHref"
                    />
                    <ItemSummary
                        v-else
                        :item="shown.item"
                        :metrics="shown.metrics"
                        :unit-economics="shown.unitEconomics"
                        :mix="shown.mix"
                        :group="shown.group"
                        :filters="filters"
                    />
                </div>
            </DialogContent>
        </DialogPortal>
    </Sheet>
</template>
