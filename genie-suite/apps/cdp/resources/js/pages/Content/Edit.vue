<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { IconAlertCircle, IconCheck, IconCloudUpload, IconInfoCircle, IconPhoto, IconTrash } from '@tabler/icons-vue';
import { computed, onBeforeUnmount, ref, useTemplateRef, watch } from 'vue';
import type { PreviewItem } from '@/components/content/PhonePreview.vue';
import PhonePreview from '@/components/content/PhonePreview.vue';
import BuilderBar from '@/components/form/BuilderBar.vue';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import FormSection from '@/components/form/FormSection.vue';
import SwitchCard from '@/components/form/SwitchCard.vue';
import Panel from '@/components/page/Panel.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { CONTENT_PAGES, CONTENT_PLATFORMS, contentButtonLabel, contentKindLabel, contentPlatformLabel } from '@/content';
import { __, formatNumber } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import type { ContentButton, ContentItemData, ContentKind, ContentPlatform, SharedProps } from '@/types/cdp';
import { useUnsaved } from '@/unsaved';

/**
 * New Banner, New Pop-up and Edit (CDP hi-fi v1.0 `banner-editor.html`, D6): what it is, chosen first (or from the
 * button pressed) and kept once saved; where it shows, the Mobile App, the Mini Program or both for a pop-up; its
 * message on a colour or an image; what its button opens; and whether it shows once saved. The phone beside the form
 * is the real screen of each platform chosen. A Voucher opens only in the Mobile App, so the button links one only
 * for a pop-up or banner shown there alone. Without the Mobile App, a pop-up on the Mini Program is all there is.
 */
const props = defineProps<{
    item: ContentItemData | null;
    kind: ContentKind | null;
    platform: ContentPlatform;
    mobileApp: boolean;
    /** The Vouchers the button may open, with why the one linked can't be given now. */
    vouchers: { id: number; name: string; problem: string | null }[];
    colours: string[];
    maxImageKb: number;
}>();

const page = usePage<SharedProps>();
const back = '/content';

const form = useForm<{
    kind: ContentKind | '';
    platforms: ContentPlatform[];
    message: string;
    background: 'colour' | 'image';
    colour: string;
    image: File | null;
    keep_image: boolean;
    button: ContentButton | '';
    voucher_id: string;
    shown: boolean;
}>({
    kind: props.item?.kind ?? props.kind ?? '',
    platforms: props.item?.platforms ?? [props.kind === 'banner' ? 'app' : props.platform],
    message: props.item?.message ?? '',
    background: props.item?.image ? 'image' : 'colour',
    colour: props.item?.colour ?? props.colours[0],
    image: null,
    keep_image: props.item?.image !== null && props.item?.image !== undefined,
    button: props.item?.button ?? '',
    voucher_id: props.item?.voucher ? String(props.item.voucher.id) : '',
    shown: props.item?.shown ?? true,
});

const title = computed(() => {
    if (props.item) {
        return props.item.kind === 'popup' ? __('Edit Pop-up') : __('Edit Banner');
    }

    return form.kind === 'popup' ? __('New Pop-up') : form.kind === 'banner' ? __('New Banner') : __('New Banner or Pop-up');
});

function setKind(kind: ContentKind): void {
    form.kind = kind;

    if (kind === 'banner') {
        form.platforms = ['app'];
    }
}

// A Voucher only for one on the Mobile App alone: choosing another platform takes the Voucher off the button.
const appAlone = computed(() => form.platforms.length === 1 && form.platforms[0] === 'app');

watch(appAlone, (alone) => {
    if (!alone && form.button === 'voucher') {
        form.button = '';
        form.voucher_id = '';
    }
});

/**
 * Where It Shows, as v1.1's platform cards: a banner on the Mobile App's homepage alone, and without the Mobile App a
 * pop-up on the Mini Program alone, each a card fixed on; otherwise a pop-up picks one platform or both.
 */
const platformCards = computed(() => {
    const sub = (platform: ContentPlatform): string =>
        platform === 'mini' ? __('Opens in the phone\'s browser') : __('The :tenant app', { tenant: usePage<SharedProps>().props.auth.tenantName ?? __('Mobile App') });

    if (form.kind === 'banner') {
        return [{ value: 'app' as ContentPlatform, label: contentPlatformLabel('app'), sub: __('Homepage'), on: true, fixed: true, test: 'where-banner' }];
    }

    if (!props.mobileApp) {
        return [{ value: 'mini' as ContentPlatform, label: contentPlatformLabel('mini'), sub: sub('mini'), on: true, fixed: true, test: 'where-mini' }];
    }

    return CONTENT_PLATFORMS.map((one) => ({ value: one, label: contentPlatformLabel(one), sub: sub(one), on: form.platforms.includes(one), fixed: false, test: `platforms-${one}` }));
});

function togglePlatform(platform: ContentPlatform): void {
    const chosen = form.platforms.includes(platform) ? form.platforms.filter((one) => one !== platform) : [...form.platforms, platform];
    form.platforms = CONTENT_PLATFORMS.filter((one) => chosen.includes(one));
}

const buttonOptions = computed(() => [
    ...CONTENT_PAGES.map((one) => ({ value: one as string, label: contentButtonLabel(one) })),
    ...(props.mobileApp && appAlone.value ? [{ value: 'voucher', label: contentButtonLabel('voucher') }] : []),
]);
const voucherOptions = computed(() => props.vouchers.map((voucher) => ({ value: String(voucher.id), label: voucher.name })));
const voucherProblem = computed(() => props.vouchers.find((voucher) => String(voucher.id) === form.voucher_id)?.problem ?? null);

function chooseButton(value: string): void {
    form.button = value as ContentButton;

    if (value === 'voucher' && form.voucher_id === '') {
        form.voucher_id = props.vouchers.find((voucher) => voucher.problem === null)?.id.toString() ?? '';
    }
}

// The colour: a swatch, the colour well, or a hex code as typed, kept while it is not a whole code yet.
const hex = ref(form.colour.toUpperCase());

watch(
    () => form.colour,
    (colour) => {
        if (colour.toLowerCase() !== normalHex(hex.value)) {
            hex.value = colour.toUpperCase();
        }
    },
);

function normalHex(value: string): string | null {
    const text = value.trim().replace(/^#?/, '#').toLowerCase();

    return /^#[0-9a-f]{6}$/.test(text) ? text : null;
}

function typedHex(value: string): void {
    hex.value = value;
    const colour = normalHex(value);

    if (colour) {
        form.colour = colour;
    }
}

const hexBad = computed(() => normalHex(hex.value) === null);

// The image: a new file, read here for its size and the preview, or the one saved.
const picker = useTemplateRef<HTMLInputElement>('picker');
const over = ref(false);
const fileError = ref('');
const local = ref<{ url: string; name: string; width: number; height: number; size: number } | null>(null);
const recommended = computed(() => (form.kind === 'popup' ? '800 x 600' : '1200 x 600'));

const image = computed(() => {
    if (local.value) {
        return local.value;
    }

    return form.keep_image && props.item?.image ? { ...props.item.image, size: null as number | null } : null;
});

function browse(): void {
    picker.value?.click();
}

function release(): void {
    if (local.value) {
        URL.revokeObjectURL(local.value.url);
        local.value = null;
    }
}

onBeforeUnmount(release);

function take(file: File | undefined): void {
    fileError.value = '';

    if (!file) {
        return;
    }

    if (!['image/png', 'image/jpeg'].includes(file.type)) {
        fileError.value = __('Use a PNG or JPG image.');

        return;
    }

    if (file.size > props.maxImageKb * 1024) {
        fileError.value = __('The image is over 5 MB.');

        return;
    }

    const url = URL.createObjectURL(file);
    const probe = new Image();
    probe.onload = () => {
        release();
        local.value = { url, name: file.name, width: probe.naturalWidth, height: probe.naturalHeight, size: file.size };
        form.image = file;
        form.keep_image = false;
        form.clearErrors('image');
    };
    probe.onerror = () => {
        URL.revokeObjectURL(url);
        fileError.value = __('This file is not a readable image.');
    };
    probe.src = url;
}

function picked(event: Event): void {
    const input = event.target as HTMLInputElement;
    take(input.files?.[0]);
    input.value = '';
}

function dropped(event: DragEvent): void {
    over.value = false;
    take(event.dataTransfer?.files[0]);
}

function removeImage(): void {
    release();
    form.image = null;
    form.keep_image = false;
}

// The preview's platform: the first chosen, or the one picked among them.
const previewOn = ref<ContentPlatform>(form.platforms[0] ?? 'app');
const previewPlatform = computed<ContentPlatform>(() => (form.platforms.includes(previewOn.value) ? previewOn.value : (form.platforms[0] ?? 'app')));

const preview = computed<PreviewItem>(() => ({
    key: props.item?.id ?? 'new',
    kind: (form.kind || 'banner') as ContentKind,
    message: form.message,
    colour: form.kind ? form.colour : '#d0d0d6',
    imageUrl: form.background === 'image' ? (image.value?.url ?? null) : null,
    button: form.button,
}));

// The other banners shown on the homepage are the list's; the preview shows this one in their place.
const tenantName = computed(() => page.props.auth.tenantName ?? '');

function error(...keys: string[]): string | undefined {
    const errors = form.errors as Record<string, string | undefined>;

    return keys.map((key) => errors[key]).find(Boolean);
}

const shownLine = computed(() =>
    form.kind === 'popup'
        ? __('Showing this hides the other pop-up on the :where.', { where: form.platforms.map(contentPlatformLabel).join(__(' and the ')) })
        : __('It joins the end of the list on All Banners and Pop-ups.'),
);

const { state: saveState, label: saveStateText } = useUnsaved(() => form.isDirty, { isNew: () => props.item === null });

function save(): void {
    form.transform((data) => ({
        ...(props.item ? { _method: 'put' } : { kind: data.kind }),
        platforms: data.platforms,
        message: data.message,
        background: data.background,
        colour: normalHex(hex.value) ?? hex.value,
        image: data.background === 'image' ? data.image : null,
        keep_image: data.background === 'image' && data.keep_image,
        button: data.button,
        voucher_id: data.button === 'voucher' ? data.voucher_id : null,
        shown: data.shown,
    })).post(props.item ? `/content/${props.item.id}` : '/content', { forceFormData: true, preserveScroll: true });
}
</script>

<template>
    <CdpLayout :title="title" :back-href="back" :trail="{ list: __('Banners and Pop-ups'), href: '/content', kind: __('Banner or Pop-up'), tile: 'grey', icon: IconPhoto }">
        <BuilderBar>
            <template #left>
                <span class="id-tile id-tile--banner" aria-hidden="true"><IconPhoto /></span>
                <b class="bbar-name" data-test="bar-name">{{ item?.message || title }}</b>
                <span class="bbar-meta">
                    <span v-if="form.kind" class="tchip">{{ contentKindLabel(form.kind) }}</span>
                    <span v-if="item" class="status-chip" :class="item.shown ? 'status-chip--good' : 'status-chip--muted'" data-test="bar-stage">{{ item.shown ? __('Shown') : __('Hidden') }}</span>
                </span>
            </template>
            <span class="save-state" :data-state="saveState" data-test="save-state">{{ saveStateText }}</span>
            <Link :href="back" class="page-btn page-btn--sec page-btn--sm" data-test="cancel">{{ __('Cancel') }}</Link>
            <button type="submit" form="content-form" class="page-btn page-btn--sm" :disabled="form.processing || !form.kind" data-test="save-content">
                {{ item ? __('Save') : __('Create') }}
            </button>
        </BuilderBar>

        <div class="@container">
            <div class="bld">
                <div class="bld-work">
                    <Panel :title="__('What Does It Say, and Where?')" panel-class="list-card form-card">
                        <form id="content-form" novalidate data-test="content-form" @submit.prevent="save">
                            <FormSection v-if="!item && mobileApp" :title="__('What Are You Adding?')">
                                <div class="ogrid" role="radiogroup" :aria-label="__('What Are You Adding?')">
                                    <label class="ochip" :class="{ on: form.kind === 'banner' }" data-test="kind-banner">
                                        <input type="radio" name="kind" value="banner" class="sr-only" :checked="form.kind === 'banner'" @change="setKind('banner')" />
                                        <span class="ochip-top"><b>{{ __('Banner') }}</b><i class="ochip-rad" aria-hidden="true" /></span>
                                        <span>{{ __('On the homepage, in the order you set') }}</span>
                                    </label>
                                    <label class="ochip" :class="{ on: form.kind === 'popup' }" data-test="kind-popup">
                                        <input type="radio" name="kind" value="popup" class="sr-only" :checked="form.kind === 'popup'" @change="setKind('popup')" />
                                        <span class="ochip-top"><b>{{ __('Pop-up') }}</b><i class="ochip-rad" aria-hidden="true" /></span>
                                        <span>{{ __('When a member opens the app, one at a time') }}</span>
                                    </label>
                                </div>
                                <p v-if="error('kind')" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ error('kind') }}</p>
                            </FormSection>

                            <template v-if="form.kind">
                                <!-- v1.1's platform cards: a banner is on the Mobile App homepage alone, a pop-up without it on the Mini Program alone. -->
                                <FormSection :title="__('Where It Shows')">
                                    <div class="chgrid chgrid--two" :class="{ 'is-bad': !!error('platforms', 'platforms.0', 'platforms.1') }" role="group" :aria-label="__('Where It Shows')" data-test="platforms">
                                        <button
                                            v-for="card in platformCards"
                                            :key="card.value"
                                            type="button"
                                            class="mchip mchip--card"
                                            :class="{ on: card.on }"
                                            :aria-pressed="card.on"
                                            :disabled="card.fixed"
                                            :data-test="card.test"
                                            @click="togglePlatform(card.value)"
                                        >
                                            <span class="mchip-top">
                                                <span class="mchip-box" aria-hidden="true"><IconCheck v-if="card.on" :size="11" :stroke-width="2.8" /></span>
                                                <b>{{ card.label }}</b>
                                            </span>
                                            <span class="mchip-sub">{{ card.sub }}</span>
                                        </button>
                                    </div>
                                    <p v-if="error('platforms', 'platforms.0', 'platforms.1')" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ error('platforms', 'platforms.0', 'platforms.1') }}</p>
                                </FormSection>

                                <FormSection :title="__('Message and Background')">
                                    <FormField :label="__('Message')" for="message" :hint="__('Up to 60 characters.')" :error="error('message')">
                                        <input
                                            id="message"
                                            v-model="form.message"
                                            class="inp"
                                            maxlength="60"
                                            autocomplete="off"
                                            :aria-invalid="!!error('message') || undefined"
                                            data-test="content-message"
                                        />
                                    </FormField>
                                    <FormField :label="__('Background')">
                                        <SegmentedSwitch
                                            v-model="form.background"
                                            :options="[
                                                { value: 'colour', label: __('Color') },
                                                { value: 'image', label: __('Image') },
                                            ]"
                                            :aria-label="__('Background')"
                                            data-test="content-background"
                                        />
                                    </FormField>
                                    <FormField v-if="form.background === 'colour'" :label="__('Color')" :error="hexBad ? __('Enter a 6 digit hex color code, for example #4F46E5.') : error('colour')">
                                        <div class="cn-colours">
                                            <div class="cn-swatches" role="group" :aria-label="__('Colors')">
                                                <button
                                                    v-for="colour in colours"
                                                    :key="colour"
                                                    type="button"
                                                    class="cn-swatch"
                                                    :class="{ on: form.colour === colour }"
                                                    :style="{ background: colour }"
                                                    :aria-label="__('Color :hex', { hex: colour.toUpperCase() })"
                                                    :aria-pressed="form.colour === colour"
                                                    :data-test="`swatch-${colour.slice(1)}`"
                                                    @click="form.colour = colour"
                                                />
                                            </div>
                                            <input type="color" class="cn-well" :value="form.colour" :aria-label="__('Pick a color')" @input="form.colour = ($event.target as HTMLInputElement).value" />
                                            <input
                                                class="inp cn-hex"
                                                :value="hex"
                                                maxlength="7"
                                                placeholder="#4F46E5"
                                                :aria-label="__('Hex color code')"
                                                :aria-invalid="hexBad || undefined"
                                                data-test="content-hex"
                                                @input="typedHex(($event.target as HTMLInputElement).value)"
                                            />
                                        </div>
                                    </FormField>
                                    <FormField v-else :label="__('Image')" :error="fileError || error('image')">
                                        <input ref="picker" type="file" accept=".png,.jpg,.jpeg,image/png,image/jpeg" class="sr-only" tabindex="-1" :aria-label="__('The image')" data-test="content-image" @change="picked" />
                                        <div v-if="image" class="up-row" data-test="content-image-row">
                                            <div class="up-meta">
                                                <div class="up-thumb" :style="{ backgroundImage: `url(&quot;${image.url}&quot;)`, backgroundSize: 'cover', backgroundPosition: 'center' }" aria-hidden="true" />
                                                <div class="min-w-0">
                                                    <b class="up-name">{{ image.name }}</b>
                                                    <div class="up-sub">
                                                        {{
                                                            image.size === null
                                                                ? __(':width x :height px', { width: image.width, height: image.height })
                                                                : __(':width x :height px, :size KB ready', { width: image.width, height: image.height, size: formatNumber(Math.max(1, Math.round(image.size / 1024))) })
                                                        }}
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="up-acts">
                                                <button type="button" class="page-btn page-btn--sec page-btn--sm" data-test="content-image-replace" @click="browse">{{ __('Replace') }}</button>
                                                <button type="button" class="page-btn page-btn--danger page-btn--sm" data-test="content-image-remove" @click="removeImage">
                                                    <IconTrash :size="14" aria-hidden="true" />{{ __('Remove') }}
                                                </button>
                                            </div>
                                        </div>
                                        <button
                                            v-else
                                            type="button"
                                            class="up-drop"
                                            :class="{ over, bad: !!(fileError || error('image')) }"
                                            data-test="content-image-drop"
                                            @click="browse"
                                            @dragenter.prevent="over = true"
                                            @dragover.prevent="over = true"
                                            @dragleave.prevent="over = false"
                                            @drop.prevent="dropped"
                                        >
                                            <span class="up-icon" aria-hidden="true"><IconCloudUpload :size="18" /></span>
                                            <b>{{ __('Drop an image here or browse') }}</b>
                                            <span class="up-sub">{{ __('PNG or JPG up to 5 MB, best at :size px', { size: recommended }) }}</span>
                                        </button>
                                    </FormField>
                                </FormSection>

                                <FormSection :title="__('Button Action')">
                                    <FormField :label="__('Button Opens')" :error="error('button')">
                                        <Dropdown
                                            :model-value="form.button"
                                            :options="buttonOptions"
                                            :placeholder="__('Choose')"
                                            :aria-label="__('Button Opens')"
                                            :invalid="!!error('button')"
                                            test-id="content-button"
                                            @update:model-value="(value) => chooseButton(String(value))"
                                        />
                                    </FormField>
                                    <FormField
                                        v-if="form.button === 'voucher'"
                                        :label="__('Voucher to Link')"
                                        :hint="voucherProblem ? __('Members don\'t see it until the voucher can be given again. :problem', { problem: voucherProblem }) : __('Members who tap the button open this voucher directly in the Mobile App.')"
                                        :error="error('voucher_id')"
                                    >
                                        <Dropdown
                                            v-model="form.voucher_id"
                                            :options="voucherOptions"
                                            searchable
                                            :placeholder="__('Choose a voucher')"
                                            :aria-label="__('Voucher to Link')"
                                            :invalid="!!error('voucher_id')"
                                            test-id="content-voucher"
                                        />
                                    </FormField>
                                    <p v-if="mobileApp && !appAlone" class="form-note form-note--in" data-test="voucher-app-only">
                                        <IconInfoCircle aria-hidden="true" />
                                        <span>{{ __('To link a voucher, show this on the Mobile App only.') }}</span>
                                    </p>
                                </FormSection>

                                <FormSection :title="__('Visibility')">
                                    <SwitchCard v-model="form.shown" :title="__('Show When Saved')" :description="shownLine" test-id="content-shown" />
                                </FormSection>
                            </template>
                        </form>
                    </Panel>
                </div>

                <aside class="bld-sum">
                    <Panel :title="__('Preview')" :description="form.kind ? undefined : __('Choose a banner or a pop-up to preview it here.')" data-test="content-preview">
                        <div v-if="form.platforms.length > 1" class="seg-switch pv-tabs" role="group" :aria-label="__('Preview on')">
                            <button v-for="one in form.platforms" :key="one" type="button" :aria-pressed="previewPlatform === one" :data-test="`preview-${one}`" @click="previewOn = one">
                                {{ contentPlatformLabel(one) }}
                            </button>
                        </div>
                        <PhonePreview :platform="previewPlatform" :banners="[]" :focus="form.kind ? preview : null" :tenant-name="tenantName" />
                    </Panel>
                </aside>
            </div>
        </div>
    </CdpLayout>
</template>
