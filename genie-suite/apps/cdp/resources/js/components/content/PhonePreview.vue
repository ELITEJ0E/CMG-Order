<script setup lang="ts">
import {
    IconBell,
    IconBook,
    IconChevronLeft,
    IconChevronRight,
    IconCopy,
    IconDeviceMobile,
    IconGift,
    IconHome,
    IconLock,
    IconMapPin,
    IconMenu2,
    IconRefresh,
    IconShare2,
    IconTicket,
    IconToolsKitchen2,
    IconUser,
    IconWorld,
    IconX,
} from '@tabler/icons-vue';
import { computed } from 'vue';
import { contentButtonText } from '@/content';
import { __ } from '@/i18n';
import type { ContentButton, ContentKind, ContentPlatform } from '@/types/cdp';

/**
 * The phone a banner or pop-up shows on (CDP hi-fi v1.0 `banner-model.js` `preview`): the Mobile App, a native app,
 * with its homepage and the banners shown there in order; or the Mini Program, a web page in the phone's browser,
 * which has no homepage banners. A pop-up in focus shows over the page; a banner in focus takes the banner's place.
 * The app's chrome is drawn, not the Tenant's own: the Tenant's name and its first letter stand for its brand.
 */
export type PreviewItem = { key: string | number; kind: ContentKind; message: string; colour: string; imageUrl: string | null; button: ContentButton | '' };

const props = defineProps<{
    platform: ContentPlatform;
    /** The banners shown on the Mobile App's homepage now, in order. */
    banners: PreviewItem[];
    /** The banner or pop-up to show; none: the homepage as it is. */
    focus: PreviewItem | null;
    tenantName: string;
}>();

const banner = computed(() => (props.focus?.kind === 'banner' ? props.focus : (props.banners[0] ?? null)));
const popup = computed(() => (props.focus?.kind === 'popup' ? props.focus : null));

// One dot for each banner shown, and one more for a new banner in focus that is not shown yet; the one in view is on.
const dots = computed(() => {
    const at = banner.value ? props.banners.findIndex((one) => one.key === banner.value?.key) : 0;
    const count = Math.max(1, props.banners.length + (at < 0 ? 1 : 0));

    return { count, at: at < 0 ? count - 1 : at };
});

/** The prototype's gradient from the colour to a darker shade of it. */
function shade(hex: string): string {
    const n = Number.parseInt(/^#[0-9a-f]{6}$/i.test(hex) ? hex.slice(1) : '4f46e5', 16);
    const part = (value: number): number => Math.round(value * 0.62);

    return `rgb(${part(n >> 16)}, ${part((n >> 8) & 255)}, ${part(n & 255)})`;
}

function background(item: PreviewItem, fade: boolean): Record<string, string> {
    if (item.imageUrl) {
        const image = `url("${item.imageUrl.replace(/"/g, '%22')}") center / cover`;

        return { background: fade ? `linear-gradient(180deg, rgb(0 0 0 / 0) 30%, rgb(0 0 0 / 0.55) 100%), ${image}` : image };
    }

    return { background: `linear-gradient(135deg, ${item.colour} 0%, ${shade(item.colour)} 100%)` };
}

const initial = computed(() => (props.tenantName.trim().charAt(0) || 'G').toUpperCase());
</script>

<template>
    <div class="pv" data-test="phone-preview" :data-platform="platform">
        <div class="pv-cap">
            <component :is="platform === 'app' ? IconDeviceMobile : IconWorld" :size="13" aria-hidden="true" />
            {{ platform === 'app' ? __('Mobile App') : __('Mini Program, in the phone\'s browser') }}
        </div>
        <div class="pv-dev" role="img" :aria-label="focus ? __('Preview of “:message”', { message: focus.message || __('Your message') }) : __('Preview of the homepage')">
            <div class="pv-scr" :class="platform">
                <div class="pv-sb" aria-hidden="true">
                    <span>9:41</span>
                    <span class="pv-isl" />
                    <span class="pv-sbr"><i /><i /><i /></span>
                </div>

                <template v-if="platform === 'app'">
                    <div class="pv-ah">
                        <span class="pv-logo">{{ initial }}</span>
                        <span class="pv-an"><b>{{ tenantName }}</b><span>{{ __('Good morning') }}</span></span>
                        <IconBell :size="18" aria-hidden="true" />
                    </div>
                    <div class="pv-pts">
                        <span>{{ __('Points') }}</span><b>1,240</b><span class="pv-tier">{{ __('Silver') }}</span>
                    </div>
                    <div v-if="banner" class="pv-ban" :style="background(banner, true)" data-test="preview-banner">
                        <span v-if="!banner.imageUrl" class="pv-img">{{ __('Image') }}</span>
                        <b>{{ banner.message || __('Your message') }}</b>
                        <span class="pv-btn">{{ contentButtonText(banner.button) }}</span>
                    </div>
                    <div v-else class="pv-noban">{{ __('No banner shows here') }}</div>
                    <div class="pv-dots" aria-hidden="true"><i v-for="index in dots.count" :key="index" :class="{ on: index - 1 === dots.at }" /></div>
                    <div class="pv-qa" aria-hidden="true">
                        <span><i><IconToolsKitchen2 :size="16" /></i>{{ __('Order') }}</span>
                        <span><i><IconGift :size="16" /></i>{{ __('Rewards') }}</span>
                        <span><i><IconTicket :size="16" /></i>{{ __('Vouchers') }}</span>
                        <span><i><IconMapPin :size="16" /></i>{{ __('Stores') }}</span>
                    </div>
                    <div class="pv-sec" aria-hidden="true">
                        <b>{{ __('Order again') }}</b>
                        <div class="pv-cards"><span /><span /></div>
                    </div>
                    <div class="pv-tab" aria-hidden="true">
                        <span class="on"><IconHome :size="18" />{{ __('Home') }}</span>
                        <span><IconToolsKitchen2 :size="18" />{{ __('Menu') }}</span>
                        <span><IconGift :size="18" />{{ __('Rewards') }}</span>
                        <span><IconUser :size="18" />{{ __('Account') }}</span>
                    </div>
                </template>

                <template v-else>
                    <div class="pv-url" aria-hidden="true">
                        <IconLock :size="11" />{{ __('Your ordering site') }}<span class="pv-rl"><IconRefresh :size="12" /></span>
                    </div>
                    <div class="pv-web" aria-hidden="true">
                        <div class="pv-wh">
                            <b class="pv-wlogo">{{ tenantName }}</b><span class="pv-wbtn">{{ __('Order now') }}</span><IconMenu2 :size="18" />
                        </div>
                        <div class="pv-wtitle">
                            <b>{{ __('Order for pickup or delivery') }}</b>
                            <span>{{ __('Choose an outlet to see its menu') }}</span>
                            <span class="pv-wsel"><IconMapPin :size="13" />{{ __('Your outlet') }}</span>
                        </div>
                        <div class="pv-sec">
                            <b>{{ __('Popular now') }}</b>
                            <div class="pv-cards"><span /><span /></div>
                        </div>
                    </div>
                    <div class="pv-btb" aria-hidden="true">
                        <IconChevronLeft :size="18" /><IconChevronRight :size="18" /><IconShare2 :size="18" /><IconBook :size="18" /><IconCopy :size="18" />
                    </div>
                </template>

                <div v-if="popup" class="pv-ov" data-test="preview-popup">
                    <div class="pv-pop" :class="{ web: platform === 'mini' }">
                        <span class="pv-x" aria-hidden="true"><IconX :size="14" /></span>
                        <div class="pv-pimg" :style="background(popup, false)">
                            <span v-if="!popup.imageUrl" class="pv-img">{{ __('Image') }}</span>
                        </div>
                        <div class="pv-pb">
                            <b>{{ popup.message || __('Your message') }}</b>
                            <span class="pv-pbtn">{{ contentButtonText(popup.button) }}</span>
                            <span v-if="platform === 'mini'" class="pv-later">{{ __('Not now') }}</span>
                        </div>
                    </div>
                </div>
                <span class="pv-hi" aria-hidden="true" />
            </div>
        </div>
    </div>
</template>
