<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { Link, useForm } from '@inertiajs/vue3';
import { IconAlertCircle, IconAlertTriangle, IconCircleCheck, IconClock, IconMessage, IconPlus, IconTrash } from '@tabler/icons-vue';
import { computed, nextTick, onBeforeUnmount, ref, useTemplateRef } from 'vue';
import BuilderBar from '@/components/form/BuilderBar.vue';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import FormSection from '@/components/form/FormSection.vue';
import MessagePreviewCard from '@/components/messaging/MessagePreviewCard.vue';
import TemplateReviewLog from '@/components/messaging/TemplateReviewLog.vue';
import WhatsappPhone from '@/components/messaging/WhatsappPhone.vue';
import Panel from '@/components/page/Panel.vue';
import { __, formatDate, formatNumber } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { useBrand } from '@/messaging';
import { useUnsaved } from '@/unsaved';
import type { Blank, ButtonKind, HeaderType, TemplateButton, TemplateCategory, TemplateContent, TemplateLimits, TemplateRow } from '@/whatsapp';
import { buttonKindLabel, buttonKindLine, exampleFor, metaName, templateBlanks, templateCategoryLabel, templateProblems, templateStatusLabel, templateStatusTone } from '@/whatsapp';

/**
 * New WhatsApp Template and Edit (CDP prototype v1.1 `whatsapp-template.html`, K4): where a WhatsApp message is
 * written. Meta lets a business start a marketing chat only with a template it approved, so the message is a template:
 * a header (none, text or an image), the message with blanks a Campaign fills for each Member, an optional footer and
 * up to three buttons. The bar, pinned under the top bar, names the template and holds Cancel, Save as Draft and Submit
 * to Meta; the preview and Meta's checks sit at the right. A check shows under its field once the field is left, or
 * all at once when Submit finds any; a draft needs only its name. While Meta reviews, the template is read only. Once
 * Meta has seen it, its name and language are Meta's key for it and stay as they are.
 */
const props = defineProps<{
    template: (TemplateRow & { wasSubmitted: boolean }) | null;
    blanks: Blank[];
    languages: { value: string; label: string }[];
    buttonTexts: Record<ButtonKind, string>;
    limits: TemplateLimits;
}>();

const brand = useBrand();
const locked = computed(() => props.template?.status === 'waiting');
const keyFixed = computed(() => props.template?.wasSubmitted ?? false);

const start = props.template?.content;
const form = useForm({
    name: props.template?.name ?? '',
    language: props.template?.language ?? 'en',
    category: (props.template?.category ?? 'marketing') as TemplateCategory,
    header_type: (start?.header_type ?? 'none') as HeaderType,
    header_text: start?.header_text ?? '',
    header_image_file: null as File | null,
    keep_image: start?.header_image !== null && start?.header_image !== undefined,
    body: start?.body ?? '',
    footer: start?.footer ?? '',
    buttons: (start?.buttons ?? [
        { kind: 'voucher', text: props.buttonTexts.voucher },
        { kind: 'optout', text: props.buttonTexts.optout },
    ]) as TemplateButton[],
    examples: { ...(start?.examples ?? {}) } as Record<string, string>,
});

const title = computed(() => (props.template ? (locked.value ? props.template.name : __('Edit WhatsApp Template')) : __('New WhatsApp Template')));

// The header image: a new one picked here, shown from the browser, or the template's own.
const picker = useTemplateRef<HTMLInputElement>('picker');
const local = ref<{ url: string; name: string } | null>(null);
const fileError = ref<string | null>(null);
const imageUrl = computed(() => local.value?.url ?? (form.keep_image ? (start?.header_image_url ?? null) : null));

function release(): void {
    if (local.value) {
        URL.revokeObjectURL(local.value.url);
        local.value = null;
    }
}

onBeforeUnmount(release);

function picked(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    fileError.value = null;

    if (!file) {
        return;
    }

    if (!['image/png', 'image/jpeg'].includes(file.type)) {
        fileError.value = __('Use a PNG or JPG image.');

        return;
    }

    if (file.size > props.limits.imageKb * 1024) {
        fileError.value = __('The image is over 5 MB.');

        return;
    }

    release();
    local.value = { url: URL.createObjectURL(file), name: file.name };
    form.header_image_file = file;
    form.keep_image = false;
    clearError('header', 'header_image_file');
}

function removeImage(): void {
    release();
    form.header_image_file = null;
    form.keep_image = false;
}

/** What the template says now, as Meta's checks and the preview read it. */
const content = computed<TemplateContent>(() => ({
    header_type: form.header_type,
    header_text: form.header_text,
    header_image: null,
    header_image_url: imageUrl.value,
    body: form.body,
    footer: form.footer,
    buttons: form.buttons,
    examples: form.examples,
}));

const problems = computed(() => templateProblems(form.name, content.value, form.category, props.blanks, props.limits, imageUrl.value !== null));
const usedBlanks = computed(() => templateBlanks(content.value));

// A check shows under its field once the field was left, or once Submit found it; the server's own errors always.
const touched = ref<Set<string>>(new Set());
const touch = (field: string): void => {
    touched.value = new Set([...touched.value, field]);
};

/** The server's errors are by Meta's fields (header, template), which are not all the form's own. */
const serverError = (field: string): string | undefined => (form.errors as Record<string, string | undefined>)[field];

function clearError(...fields: string[]): void {
    form.clearErrors(...(fields as never[]));
}

function error(field: string): string | undefined {
    const server = serverError(field);

    if (server) {
        return server;
    }

    return touched.value.has(field) ? problems.value.find((problem) => problem.field === field)?.message : undefined;
}

/** Takes the reader to a field a check is about. */
async function goTo(field: string): Promise<void> {
    touch(field);
    await nextTick();
    const control = document.querySelector<HTMLElement>(`[data-field="${field}"]`);
    control?.scrollIntoView({ block: 'center' });
    control?.focus();
}

const fill = (key: string): string | null => exampleFor(key, form.examples, props.blanks);

const message = computed(() => ({
    headerText: form.header_type === 'text' ? form.header_text : null,
    imageUrl: form.header_type === 'image' ? imageUrl.value : null,
    body: form.body,
    footer: form.footer,
    buttons: form.buttons,
}));

// The message's field buttons put the blank where the cursor is, with a space before it when it needs one.
const bodyBox = useTemplateRef<HTMLTextAreaElement>('bodyBox');

async function insert(key: string): Promise<void> {
    const box = bodyBox.value;
    const at = box?.selectionStart ?? form.body.length;
    const end = box?.selectionEnd ?? at;
    const before = form.body.slice(0, at);
    const gap = before !== '' && !/\s$/.test(before) ? ' ' : '';
    const blank = `{{${key}}}`;

    form.body = before + gap + blank + form.body.slice(end);
    await nextTick();
    const cursor = (before + gap + blank).length;
    box?.focus();
    box?.setSelectionRange(cursor, cursor);
}

function setHeader(type: HeaderType): void {
    form.header_type = type;
    clearError('header');
}

function setKind(button: TemplateButton, kind: ButtonKind): void {
    // Text left as the old kind's own words follows the new kind.
    if (button.text.trim() === '' || button.text === props.buttonTexts[button.kind]) {
        button.text = props.buttonTexts[kind];
    }

    button.kind = kind;
}

function addButton(): void {
    const used = form.buttons.map((button) => button.kind);
    const kind = (['url', 'voucher', 'call', 'optout'] as ButtonKind[]).find((one) => !used.includes(one)) ?? 'url';
    form.buttons.push({ kind, text: props.buttonTexts[kind] });
}

const KIND_OPTIONS = computed(() => (['voucher', 'url', 'call', 'optout'] as ButtonKind[]).map((kind) => ({ value: kind, label: buttonKindLabel(kind) })));

const submitLabel = computed(() =>
    props.template?.status === 'approved' ? __('Submit Changes to Meta') : props.template?.status === 'rejected' ? __('Submit Again') : __('Submit to Meta'),
);

function save(submit: boolean): void {
    if (submit && problems.value.length > 0) {
        touched.value = new Set(problems.value.map((problem) => problem.field));
        void goTo(problems.value[0].field);

        return;
    }

    if (!submit && form.name.trim() === '') {
        void goTo('name');

        return;
    }

    // `submit` is the form helper's own name, so it is added as the form is sent.
    form.transform((data) => ({
        ...data,
        submit,
        header_image_file: data.header_type === 'image' ? data.header_image_file : null,
        examples: Object.fromEntries(usedBlanks.value.map((key) => [key, data.examples[key] ?? ''])),
        ...(props.template ? { _method: 'put' } : {}),
    })).post(props.template ? `/messaging/templates/${props.template.id}` : '/messaging/templates', {
        forceFormData: true,
        preserveScroll: true,
        onError: (errors) => {
            const first = Object.keys(errors).find((field) => field !== 'template');

            if (first) {
                void goTo(first.replace(/^header_image_file$/, 'header'));
            }
        },
    });
}

const { state: saveTone } = useUnsaved(() => form.isDirty && !locked.value);

const saveState = computed(() => (locked.value ? __('Read-only during review') : form.isDirty ? __('Unsaved changes') : props.template ? __('No changes') : __('Not saved yet')));

const reviewLine = computed(() => {
    const template = props.template;

    switch (template?.status) {
        case 'approved':
            return __('Approved on :day. Editing submits a new version for review while campaigns keep sending this approved version.', { day: formatDate(template.updatedOn) });
        case 'draft':
            return __('Saved as draft on :day. Not submitted to Meta yet.', { day: formatDate(template.updatedOn) });
        case undefined:
            return __('New template. Submit to Meta when ready for review.');
        default:
            return null;
    }
});

const phone = ref(false);
const count = (text: string | null, max: number): string => __(':count of :max', { count: formatNumber((text ?? '').length), max: formatNumber(max) });
</script>

<template>
    <CdpLayout :title="title" back-href="/messaging/templates" :trail="{ list: __('WhatsApp Templates'), href: '/messaging/templates', kind: __('WhatsApp Template'), tile: 'grey', icon: IconMessage }">
        <BuilderBar>
            <template #left>
                <span class="id-tile id-tile--more" aria-hidden="true"><IconMessage /></span>
                <b class="bbar-name" data-test="bar-name">{{ form.name || title }}</b>
                <span class="bbar-meta">
                    <span v-if="template" class="status-chip" :class="templateStatusTone(template.status)">{{ templateStatusLabel(template.status) }}</span>
                    <span class="tchip" :class="{ 'tchip--sky': form.category === 'utility' }">{{ templateCategoryLabel(form.category) }}</span>
                </span>
            </template>

            <span class="save-state" :data-state="saveTone" data-test="save-state">{{ saveState }}</span>
            <Link v-if="locked" href="/messaging/templates" class="page-btn page-btn--sec page-btn--sm" data-test="back-to-templates">{{ __('Back to Templates') }}</Link>
            <template v-else>
                <Link href="/messaging/templates" class="page-btn page-btn--sec page-btn--sm" data-test="cancel">{{ __('Cancel') }}</Link>
                <button v-if="template?.status !== 'approved'" type="button" class="page-btn page-btn--sec page-btn--sm" :disabled="form.processing" data-test="save-draft" @click="save(false)">
                    {{ __('Save as Draft') }}
                </button>
                <button
                    type="button"
                    class="page-btn page-btn--sm"
                    :aria-disabled="problems.some((problem) => touched.has(problem.field)) || undefined"
                    :disabled="form.processing"
                    data-test="submit-template"
                    @click="save(true)"
                >
                    {{ submitLabel }}
                </button>
            </template>
        </BuilderBar>

        <p v-if="serverError('template')" class="form-note form-note--bad" role="alert" data-test="template-error"><IconAlertCircle aria-hidden="true" />{{ serverError('template') }}</p>

        <div class="@container">
            <div class="bld">
                <div class="bld-work">
                    <Panel :title="__('Template')" panel-class="list-card form-card">
                        <FormSection :title="__('Template Name')" :description="__('Internal name shown in Beely and Meta.')">
                            <FormField
                                for="template-name"
                                :label="__('Template Name')"
                                :error="error('name')"
                                :hint="keyFixed ? __('Submitted to Meta as :name. Fixed once submitted.', { name: template?.metaName ?? '' }) : form.name.trim() ? __('Submitted to Meta as :name', { name: metaName(form.name) }) : undefined"
                            >
                                <input
                                    id="template-name"
                                    v-model="form.name"
                                    class="inp w-full max-w-[520px]"
                                    :maxlength="limits.name"
                                    :disabled="locked || keyFixed"
                                    :aria-invalid="!!error('name') || undefined"
                                    data-field="name"
                                    data-test="template-name"
                                    @blur="touch('name')"
                                    @input="form.clearErrors('name')"
                                />
                            </FormField>
                        </FormSection>

                        <FormSection :title="__('Category')">
                            <div class="ogrid" role="radiogroup" :aria-label="__('Category')" :class="{ 'sel-bad': !!error('category') }" data-field="category" tabindex="-1">
                                <label class="ochip" :class="{ on: form.category === 'marketing', 'is-disabled': locked }" data-test="category-marketing">
                                    <input v-model="form.category" type="radio" name="category" value="marketing" class="sr-only" :disabled="locked" @change="touch('category')" />
                                    <span class="ochip-top"><b>{{ __('Marketing') }}</b><i class="ochip-rad" aria-hidden="true" /></span>
                                    <span>{{ __('Offers, announcements, and reminders. Members can opt out.') }}</span>
                                </label>
                                <label class="ochip" :class="{ on: form.category === 'utility', 'is-disabled': locked }" data-test="category-utility">
                                    <input v-model="form.category" type="radio" name="category" value="utility" class="sr-only" :disabled="locked" @change="touch('category')" />
                                    <span class="ochip-top"><b>{{ __('Utility') }}</b><i class="ochip-rad" aria-hidden="true" /></span>
                                    <span>{{ __('Order and account updates only. No promotional offers.') }}</span>
                                </label>
                            </div>
                            <p v-if="error('category')" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ error('category') }}</p>
                        </FormSection>

                        <FormSection :title="__('Language')">
                            <div class="w-full max-w-[290px]">
                                <Dropdown v-model="form.language" :options="languages" :aria-label="__('Language')" :disabled="locked || keyFixed" test-id="template-language" />
                            </div>
                        </FormSection>
                    </Panel>

                    <Panel :title="__('Message')" panel-class="list-card form-card">
                        <FormSection :title="__('Header')" :description="__('Optional text or image above the message.')">
                            <div class="seg-tabs" role="group" :aria-label="__('Header')">
                                <button
                                    v-for="type in ['none', 'text', 'image'] as HeaderType[]"
                                    :key="type"
                                    type="button"
                                    :class="{ on: form.header_type === type }"
                                    :aria-pressed="form.header_type === type"
                                    :disabled="locked"
                                    :data-test="`header-${type}`"
                                    @click="setHeader(type)"
                                >
                                    {{ { none: __('None'), text: __('Text'), image: __('Image') }[type] }}
                                </button>
                            </div>
                            <FormField v-if="form.header_type === 'text'" for="header-text" :label="__('Header Text')" :error="error('header')" :hint="`${count(form.header_text, limits.header)}, ${__('up to one field')}`">
                                <input
                                    id="header-text"
                                    v-model="form.header_text"
                                    class="inp w-full max-w-[520px]"
                                    :disabled="locked"
                                    :aria-invalid="!!error('header') || undefined"
                                    data-field="header"
                                    data-test="header-text"
                                    @blur="touch('header')"
                                    @input="clearError('header')"
                                />
                            </FormField>
                            <FormField v-if="form.header_type === 'image'" :label="__('Header Image')" :error="fileError ?? error('header_image_file') ?? error('header')" :hint="__('PNG or JPG up to 5 MB. Meta reviews this sample image.')">
                                <input ref="picker" type="file" accept=".png,.jpg,.jpeg,image/png,image/jpeg" class="sr-only" tabindex="-1" :aria-label="__('Header image')" data-test="header-image-file" @change="picked" />
                                <div v-if="imageUrl" class="up-row" data-test="header-image">
                                    <div class="up-meta">
                                        <div class="up-thumb" :style="{ backgroundImage: `url(${JSON.stringify(imageUrl)})`, backgroundSize: 'cover', backgroundPosition: 'center' }" aria-hidden="true" />
                                        <b class="up-name">{{ local?.name ?? __('Header image') }}</b>
                                    </div>
                                    <div v-if="!locked" class="up-acts">
                                        <button type="button" class="page-btn page-btn--sec page-btn--sm" @click="picker?.click()">{{ __('Replace') }}</button>
                                        <button type="button" class="page-btn page-btn--danger page-btn--sm" data-test="remove-header-image" @click="removeImage"><IconTrash :size="14" aria-hidden="true" />{{ __('Remove') }}</button>
                                    </div>
                                </div>
                                <button v-else-if="!locked" type="button" class="page-btn page-btn--sec page-btn--sm self-start" data-field="header" data-test="upload-header-image" @click="picker?.click()">
                                    <IconPlus aria-hidden="true" />{{ __('Upload Image') }}
                                </button>
                            </FormField>
                        </FormSection>

                        <FormSection :title="__('Message')" :description="__('Personalisation fields fill in for each member when sent.')">
                            <FormField for="template-body" :label="__('Message')" :error="error('body')" :hint="`${count(form.body, limits.body)}. ${__('Use *word* for bold.')}`">
                                <div v-if="!locked" class="wt-ins">
                                    <span>{{ __('Insert field:') }}</span>
                                    <button v-for="blank in blanks" :key="blank.key" type="button" class="page-btn page-btn--sec page-btn--sm" :data-test="`insert-${blank.key}`" @click="insert(blank.key)">
                                        {{ blank.label }}
                                    </button>
                                </div>
                                <textarea
                                    id="template-body"
                                    ref="bodyBox"
                                    v-model="form.body"
                                    class="inp wt-text"
                                    rows="6"
                                    :disabled="locked"
                                    :aria-invalid="!!error('body') || undefined"
                                    data-field="body"
                                    data-test="template-body"
                                    @blur="touch('body')"
                                    @input="form.clearErrors('body')"
                                />
                            </FormField>
                        </FormSection>

                        <FormSection :title="__('Footer')" :description="__('Optional muted text under the message. Plain text only.')">
                            <FormField for="template-footer" :label="__('Footer')" optional :error="error('footer')" :hint="count(form.footer, limits.footer)">
                                <input
                                    id="template-footer"
                                    v-model="form.footer"
                                    class="inp w-full max-w-[520px]"
                                    :disabled="locked"
                                    :aria-invalid="!!error('footer') || undefined"
                                    data-field="footer"
                                    data-test="template-footer"
                                    @blur="touch('footer')"
                                    @input="form.clearErrors('footer')"
                                />
                            </FormField>
                        </FormSection>

                        <FormSection :title="__('Buttons')" :description="__('Optional, up to three buttons under the message.')">
                            <div v-if="form.buttons.length > 0" class="wt-buttons">
                                <div v-for="(button, i) in form.buttons" :key="i" class="wt-button" :data-test="`button-${i}`">
                                    <div class="wt-brow">
                                        <div class="fld">
                                            <span class="fld-l">{{ __('Button Opens') }}</span>
                                            <Dropdown
                                                :model-value="button.kind"
                                                :options="KIND_OPTIONS"
                                                :aria-label="__('Button :number opens', { number: i + 1 })"
                                                :disabled="locked"
                                                :test-id="`button-kind-${i}`"
                                                @update:model-value="(kind) => setKind(button, kind as ButtonKind)"
                                            />
                                        </div>
                                        <div class="fld">
                                            <label class="fld-l" :for="`button-text-${i}`">{{ __('Button Text') }}</label>
                                            <input
                                                :id="`button-text-${i}`"
                                                v-model="button.text"
                                                class="inp"
                                                maxlength="40"
                                                :disabled="locked"
                                                :data-field="`buttons.${i}`"
                                                :data-test="`button-text-${i}`"
                                                @blur="touch(`buttons.${i}`)"
                                            />
                                        </div>
                                        <button v-if="!locked" type="button" class="cond-del" :aria-label="__('Remove button :number', { number: i + 1 })" :title="__('Remove')" @click="form.buttons.splice(i, 1)">
                                            <IconTrash :size="14" aria-hidden="true" />
                                        </button>
                                    </div>
                                    <FormField v-if="button.kind === 'url'" :for="`button-url-${i}`" :label="__('Web Address')">
                                        <input :id="`button-url-${i}`" v-model="button.url" class="inp" placeholder="https://" :disabled="locked" :data-test="`button-url-${i}`" @blur="touch(`buttons.${i}`)" />
                                    </FormField>
                                    <FormField v-if="button.kind === 'call'" :for="`button-phone-${i}`" :label="__('Phone Number')">
                                        <input :id="`button-phone-${i}`" v-model="button.phone" class="inp max-w-[290px]" placeholder="+60 3 2345 6789" inputmode="tel" :disabled="locked" @blur="touch(`buttons.${i}`)" />
                                    </FormField>
                                    <p class="fld-hint">{{ buttonKindLine(button.kind) }}</p>
                                    <p v-if="error(`buttons.${i}`)" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ error(`buttons.${i}`) }}</p>
                                </div>
                            </div>
                            <p v-else class="fld-hint">{{ __('No buttons added. Members can still reply.') }}</p>
                            <div v-if="form.buttons.length < limits.buttons && !locked">
                                <button type="button" class="page-btn page-btn--sec page-btn--sm" data-test="add-button" @click="addButton"><IconPlus aria-hidden="true" />{{ __('Add Button') }}</button>
                            </div>
                        </FormSection>
                    </Panel>

                    <Panel v-if="usedBlanks.length > 0" :title="__('Sample Values for Meta')" panel-class="list-card form-card">
                        <FormSection :title="__('Sample Values')" :description="__('Meta checks each field with a sample value during review. Members never see these.')">
                            <div class="wt-ex">
                                <label v-for="key in usedBlanks" :key="key" class="wt-exr">
                                    <span class="wac-v nb" v-text="`{{${key}}}`" />
                                    <input
                                        v-model="form.examples[key]"
                                        class="inp"
                                        :placeholder="blanks.find((blank) => blank.key === key)?.example ?? ''"
                                        :disabled="locked"
                                        :data-test="`example-${key}`"
                                    />
                                </label>
                            </div>
                        </FormSection>
                    </Panel>
                </div>

                <aside class="bld-sum">
                    <MessagePreviewCard :whatsapp="message" :channels="['whatsapp']" :fill="fill" :brand="brand">
                        <template #footer>
                            <div class="wac-foot">
                                <span class="wac-note">{{ __('Example values shown') }}</span>
                                <button type="button" class="lnk-btn" data-test="preview-phone" @click="phone = true">{{ __('Preview on Phone') }}</button>
                            </div>
                        </template>
                    </MessagePreviewCard>

                    <section class="wtp-card" data-test="meta-review">
                        <div class="wtp-ch">
                            <h2>{{ __('Meta Review') }}</h2>
                            <span v-if="template" class="status-chip" :class="templateStatusTone(template.status)">{{ templateStatusLabel(template.status) }}</span>
                        </div>
                        <p v-if="reviewLine" class="wt-stat">{{ reviewLine }}</p>
                        <ul v-else class="wt-ck">
                            <li v-if="template?.status === 'rejected'" class="wt-ckr wt-ckr--bad">
                                <span class="wt-cki"><IconAlertCircle aria-hidden="true" /></span>
                                <span><b>{{ __('Rejected on :day.', { day: formatDate(template.updatedOn) }) }}</b> {{ template.rejection }}</span>
                            </li>
                            <li v-else class="wt-ckr wt-ckr--warn">
                                <span class="wt-cki"><IconClock aria-hidden="true" /></span>
                                <span>
                                    <b>{{ __('Under Meta review') }}</b>
                                    {{ __('since :day (usually within 24 hours). Editing unlocks once review finishes.', { day: formatDate(template?.updatedOn ?? '') }) }}
                                </span>
                            </li>
                        </ul>

                        <ul v-if="!locked" class="wt-ck wt-ck--top" data-test="meta-checks">
                            <li v-for="(problem, i) in problems" :key="i" class="wt-ckr wt-ckr--warn">
                                <span class="wt-cki"><IconAlertTriangle aria-hidden="true" /></span>
                                <button type="button" class="lnk-btn wt-ckb" @click="goTo(problem.field)">{{ problem.message }}</button>
                            </li>
                            <li v-if="problems.length === 0" class="wt-ckr wt-ckr--good" data-test="ready-to-submit">
                                <span class="wt-cki"><IconCircleCheck aria-hidden="true" /></span>
                                <span><b>{{ __('Ready to submit') }}</b> {{ __('all Meta formatting and category checks passed') }}</span>
                            </li>
                        </ul>

                        <div v-if="template" class="wt-logwrap">
                            <div class="wtp-ch">
                                <h3>{{ __('Review Log') }}</h3>
                                <Link href="/change-log?area=messaging">{{ __('Change Log') }}</Link>
                            </div>
                            <TemplateReviewLog :events="template.log" />
                        </div>
                    </section>
                </aside>
            </div>
        </div>

        <Dialog v-model:open="phone">
            <DialogContent class="sm:max-w-[360px]">
                <DialogHeader>
                    <DialogTitle>{{ __('Phone Preview') }}</DialogTitle>
                    <DialogDescription class="sr-only">{{ __('The message as the member sees it on WhatsApp, with example values.') }}</DialogDescription>
                </DialogHeader>
                <WhatsappPhone :message="message" :header-type="form.header_type" :brand="brand" :fill="fill" />
            </DialogContent>
        </Dialog>
    </CdpLayout>
</template>
