<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { Link, router, usePage } from '@inertiajs/vue3';
import { IconChevronDown, IconChevronUp, IconDeviceMobile, IconPencil, IconPlus, IconWorld } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import type { PreviewItem } from '@/components/content/PhonePreview.vue';
import PhonePreview from '@/components/content/PhonePreview.vue';
import EmptyCard from '@/components/page/EmptyCard.vue';
import PageBar from '@/components/page/PageBar.vue';
import Panel from '@/components/page/Panel.vue';
import { CONTENT_PLATFORMS, contentButtonLabel, contentPlatformLabel } from '@/content';
import { __, formatNumber } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import type { ContentItemData, ContentPlatform, SharedProps } from '@/types/cdp';

/**
 * All Banners and Pop-ups (CDP hi-fi v1.0 `content.html`, D6): one page, as the prototype lays it out. A platform
 * switch says which is being looked at, the Mobile App or the Mini Program; then the homepage banners in the order
 * Members see them (the Mobile App's only), the pop-ups, and the phone beside them. A click on a row previews it, and
 * again shows the homepage; Edit opens the editor, as there is no record page. Showing a pop-up hides any other on a
 * platform it shares, and the toast says which. Without the Mobile App, only the Mini Program's pop-ups are here.
 */
const props = defineProps<{
    items: ContentItemData[];
    mobileApp: boolean;
    platform: ContentPlatform;
}>();

const page = usePage<SharedProps>();
const platform = ref<ContentPlatform>(props.mobileApp ? props.platform : 'mini');
const focusId = ref<number | null>(null);

const banners = computed(() => (platform.value === 'app' ? props.items.filter((item) => item.kind === 'banner') : []));
const popups = computed(() => props.items.filter((item) => item.kind === 'popup' && item.platforms.includes(platform.value)));
const focus = computed(() => [...banners.value, ...popups.value].find((item) => item.id === focusId.value) ?? null);

// A row that leaves the platform in view, or the list, is no longer in focus.
watch([platform, () => props.items], () => {
    if (focusId.value !== null && focus.value === null) {
        focusId.value = null;
    }
});

const platformOptions = computed(() => CONTENT_PLATFORMS.map((one) => ({ value: one, label: contentPlatformLabel(one) })));

function previewOf(item: ContentItemData): PreviewItem {
    return { key: item.id, kind: item.kind, message: item.message, colour: item.colour, imageUrl: item.image?.url ?? null, button: item.button };
}

const shownBanners = computed(() => banners.value.filter((item) => item.shown).map(previewOf));

function toggleFocus(item: ContentItemData): void {
    focusId.value = focusId.value === item.id ? null : item.id;
}

function thumb(item: ContentItemData): Record<string, string> {
    return item.image ? { backgroundImage: `url("${item.image.url.replace(/"/g, '%22')}")` } : { background: `linear-gradient(135deg, ${item.colour}, ${item.colour}cc)` };
}

function setShown(item: ContentItemData, shown: boolean): void {
    router.put(`/content/${item.id}/shown`, { shown }, { preserveScroll: true, preserveState: true });
}

function move(item: ContentItemData, by: -1 | 1): void {
    router.post(`/content/${item.id}/move`, { by }, { preserveScroll: true, preserveState: true });
}

// Delete, after the prototype's confirm: it leaves the platforms at once.
const deleting = ref<ContentItemData | null>(null);
const deleteOpen = computed({
    get: () => deleting.value !== null,
    set: (open: boolean) => {
        if (!open) {
            deleting.value = null;
        }
    },
});
const deleteBusy = ref(false);

function confirmDelete(): void {
    const item = deleting.value;

    if (item === null) {
        return;
    }

    router.delete(`/content/${item.id}`, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => (deleteBusy.value = true),
        onFinish: () => {
            deleteBusy.value = false;
            deleting.value = null;
        },
    });
}

const deleteLine = computed(() =>
    deleting.value
        ? __(':message leaves the :where at once. This cannot be undone.', {
              message: deleting.value.message,
              where: deleting.value.platforms.map(contentPlatformLabel).join(__(' and the ')),
          })
        : '',
);

const tenantName = computed(() => page.props.auth.tenantName ?? '');
</script>

<template>
    <CdpLayout :title="__('All Banners and Pop-ups')">
        <PageBar>
            <template v-if="mobileApp && items.length > 0" #lead>
                <div class="seg-switch" role="group" :aria-label="__('Platform')" data-test="content-platform">
                    <button v-for="option in platformOptions" :key="option.value" type="button" :aria-pressed="platform === option.value" :data-test="`platform-${option.value}`" @click="platform = option.value">
                        <component :is="option.value === 'app' ? IconDeviceMobile : IconWorld" :size="14" aria-hidden="true" />{{ option.label }}
                    </button>
                </div>
            </template>
            <template v-if="mobileApp">
                <Link href="/content/create?type=popup" class="page-btn page-btn--sec" data-test="add-popup"><IconPlus :size="14" aria-hidden="true" />{{ __('Add Pop-up') }}</Link>
                <Link href="/content/create?type=banner" class="page-btn" data-test="add-banner">{{ __('Add Banner') }}</Link>
            </template>
            <Link v-else href="/content/create?type=popup&on=mini" class="page-btn" data-test="add-popup"><IconPlus :size="14" aria-hidden="true" />{{ __('Add Pop-up') }}</Link>
        </PageBar>

        <EmptyCard
            v-if="items.length === 0"
            :title="mobileApp ? __('No banners or pop-ups yet') : __('No pop-ups yet')"
            :line="mobileApp ? __('Put a banner or pop-up in the Mobile App or the Mini Program.') : __('Put a pop-up in the Mini Program.')"
            :action="mobileApp ? { label: __('Add Banner'), href: '/content/create?type=banner' } : { label: __('Add Pop-up'), href: '/content/create?type=popup&on=mini' }"
            data-test="content-empty"
        />

        <div v-else class="@container">
            <div class="cn-grid">
                <div class="cn-main">
                    <!-- The Mini Program has no homepage banners (Tim, 13 Nov): its view lists pop-ups only. -->
                    <Panel v-if="platform === 'app'" :title="__('Homepage Banners')" panel-class="list-card" data-test="content-banners">
                        <template #actions>
                            <span class="wt-count">{{ banners.length === 1 ? __('Showing 1 of 1 banner') : __('Showing :count of :count banners', { count: formatNumber(banners.length) }) }}</span>
                        </template>
                        <div v-if="banners.length > 0" class="cn-list">
                            <div
                                v-for="(item, index) in banners"
                                :key="item.id"
                                class="cn-row"
                                :class="{ sel: item.id === focusId, off: !item.shown }"
                                :data-test="`content-row-${item.id}`"
                                @click="toggleFocus(item)"
                            >
                                <span class="cn-ord" @click.stop>
                                    <button type="button" :disabled="index === 0" :aria-label="__('Move up')" :data-test="`move-up-${item.id}`" @click="move(item, -1)"><IconChevronUp :size="14" aria-hidden="true" /></button>
                                    <button type="button" :disabled="index === banners.length - 1" :aria-label="__('Move down')" :data-test="`move-down-${item.id}`" @click="move(item, 1)">
                                        <IconChevronDown :size="14" aria-hidden="true" />
                                    </button>
                                </span>
                                <span class="cn-thumb" :style="thumb(item)" aria-hidden="true" />
                                <span class="cn-text">
                                    <button type="button" class="text-left" :aria-pressed="item.id === focusId" :aria-label="__('Preview :message', { message: item.message })" @click.stop="toggleFocus(item)">
                                        <b>{{ item.message }}</b>
                                    </button>
                                    <span class="cn-meta">{{ __('Button: :what', { what: contentButtonLabel(item.button) }) }}</span>
                                    <span class="cn-plats"><span v-for="one in item.platforms" :key="one" class="pchip" :class="`pchip-${one}`">{{ contentPlatformLabel(one) }}</span></span>
                                </span>
                                <label class="cn-show" :title="item.shown ? __('Members see it') : __('Hidden from members')" @click.stop>
                                    <span class="vswitch">
                                        <input type="checkbox" role="switch" :checked="item.shown" :aria-label="__('Shown')" :data-test="`shown-${item.id}`" @change="setShown(item, ($event.target as HTMLInputElement).checked)" />
                                        <i aria-hidden="true" />
                                    </span>
                                    {{ item.shown ? __('Shown') : __('Hidden') }}
                                </label>
                                <span class="cn-acts" @click.stop>
                                    <Link :href="`/content/${item.id}/edit`" class="page-btn page-btn--sec page-btn--sm" :data-test="`edit-${item.id}`"><IconPencil :size="13" aria-hidden="true" />{{ __('Edit') }}</Link>
                                    <button type="button" class="page-btn page-btn--danger page-btn--sm" :data-test="`delete-${item.id}`" @click="deleting = item">{{ __('Delete') }}</button>
                                </span>
                            </div>
                        </div>
                        <p v-else class="cn-none">
                            {{ __('No homepage banner yet.') }} <Link href="/content/create?type=banner">{{ __('Add Banner') }}</Link>
                        </p>
                    </Panel>

                    <Panel :title="__('Pop-ups')" panel-class="list-card" data-test="content-popups">
                        <template #actions>
                            <span class="wt-count">{{ popups.length === 1 ? __('Showing 1 of 1 pop-up') : __('Showing :count of :count pop-ups', { count: formatNumber(popups.length) }) }}</span>
                        </template>
                        <div v-if="popups.length > 0" class="cn-list">
                            <div
                                v-for="item in popups"
                                :key="item.id"
                                class="cn-row"
                                :class="{ sel: item.id === focusId, off: !item.shown }"
                                :data-test="`content-row-${item.id}`"
                                @click="toggleFocus(item)"
                            >
                                <span class="cn-thumb pop" :style="thumb(item)" aria-hidden="true" />
                                <span class="cn-text">
                                    <button type="button" class="text-left" :aria-pressed="item.id === focusId" :aria-label="__('Preview :message', { message: item.message })" @click.stop="toggleFocus(item)">
                                        <b>{{ item.message }}</b>
                                    </button>
                                    <span class="cn-meta">{{ __('Button: :what', { what: contentButtonLabel(item.button) }) }}</span>
                                    <span class="cn-plats">
                                        <span v-for="one in item.platforms.filter((one) => mobileApp || one === 'mini')" :key="one" class="pchip" :class="`pchip-${one}`">{{ contentPlatformLabel(one) }}</span>
                                    </span>
                                </span>
                                <label class="cn-show" :title="item.shown ? __('Members see it') : __('Hidden from members')" @click.stop>
                                    <span class="vswitch">
                                        <input type="checkbox" role="switch" :checked="item.shown" :aria-label="__('Shown')" :data-test="`shown-${item.id}`" @change="setShown(item, ($event.target as HTMLInputElement).checked)" />
                                        <i aria-hidden="true" />
                                    </span>
                                    {{ item.shown ? __('Shown') : __('Hidden') }}
                                </label>
                                <span class="cn-acts" @click.stop>
                                    <Link :href="`/content/${item.id}/edit`" class="page-btn page-btn--sec page-btn--sm" :data-test="`edit-${item.id}`"><IconPencil :size="13" aria-hidden="true" />{{ __('Edit') }}</Link>
                                    <button type="button" class="page-btn page-btn--danger page-btn--sm" :data-test="`delete-${item.id}`" @click="deleting = item">{{ __('Delete') }}</button>
                                </span>
                            </div>
                        </div>
                        <p v-else class="cn-none">
                            {{ __('No pop-up on the :platform yet.', { platform: contentPlatformLabel(platform) }) }}
                            <Link :href="`/content/create?type=popup&on=${platform}`">{{ __('Add Pop-up') }}</Link>
                        </p>
                    </Panel>
                </div>

                <aside class="cn-side">
                    <Panel :title="__('Preview')" :description="focus ? __('Click the item again to see the homepage') : __('Click a banner or pop-up to preview it')" data-test="content-preview">
                        <PhonePreview :platform="platform" :banners="shownBanners" :focus="focus ? previewOf(focus) : null" :tenant-name="tenantName" />
                    </Panel>
                </aside>
            </div>
        </div>

        <Dialog v-model:open="deleteOpen">
            <DialogContent class="sm:max-w-md" data-test="delete-dialog">
                <DialogHeader>
                    <DialogTitle>{{ deleting?.kind === 'banner' ? __('Delete this banner?') : __('Delete this pop-up?') }}</DialogTitle>
                    <DialogDescription>{{ deleteLine }}</DialogDescription>
                </DialogHeader>
                <div class="flex justify-end gap-2">
                    <button type="button" class="page-btn page-btn--sec page-btn--sm" @click="deleting = null">{{ __('Cancel') }}</button>
                    <button type="button" class="page-btn page-btn--danger page-btn--sm" :disabled="deleteBusy" data-test="confirm-delete" @click="confirmDelete">
                        {{ __('Delete') }}
                    </button>
                </div>
            </DialogContent>
        </Dialog>
    </CdpLayout>
</template>
