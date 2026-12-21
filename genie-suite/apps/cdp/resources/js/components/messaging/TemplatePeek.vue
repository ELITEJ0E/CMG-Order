<script setup lang="ts">
import { Dialog, DialogContent as ModalContent, DialogDescription as ModalDescription, DialogHeader as ModalHeader, DialogTitle as ModalTitle } from '@genie/ui/components/dialog';
import { Link } from '@inertiajs/vue3';
import { IconAlertCircle, IconClock, IconExternalLink, IconX } from '@tabler/icons-vue';
import { DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui';
import { computed, ref } from 'vue';
import { __, formatDate } from '@/i18n';
import { useBrand } from '@/messaging';
import type { Blank, TemplateRow } from '@/whatsapp';
import { exampleFor, templateCategoryLabel, templateFromLabel, templateStatusLabel, templateStatusTone } from '@/whatsapp';
import MessagePreviewCard from './MessagePreviewCard.vue';
import TemplateReviewLog from './TemplateReviewLog.vue';
import WhatsappPhone from './WhatsappPhone.vue';

/**
 * A WhatsApp template's peek (CDP prototype v1.1 `whatsapp-templates.html` `openPeek`): over the list, its name with
 * Open Full Page and Close, its status, category, who it is from and its language; then its preview with Meta's
 * examples in the blanks, and its Meta Review (why Meta rejected it, or that Meta is reviewing it, and the log). Edit
 * Template at the foot, or View Full Template while Meta reviews.
 */
const props = defineProps<{ template: TemplateRow | null; blanks: Blank[]; languages: Record<string, string> }>();
const open = defineModel<boolean>('open', { required: true });

const brand = useBrand();
const phone = ref(false);

const href = computed(() => (props.template ? `/messaging/templates/${props.template.id}` : '#'));
const fill = (key: string): string | null => (props.template ? exampleFor(key, props.template.content.examples, props.blanks) : null);

const message = computed(() => {
    const content = props.template?.content;

    return {
        headerText: content?.header_type === 'text' ? content.header_text : null,
        imageUrl: content?.header_type === 'image' ? content.header_image_url : null,
        body: content?.body ?? '',
        footer: content?.footer ?? null,
        buttons: content?.buttons ?? [],
    };
});
</script>

<template>
    <DialogRoot v-model:open="open">
        <DialogPortal>
            <DialogOverlay class="rec-scrim" />
            <DialogContent v-if="template" class="rec-sheet wtp" data-test="template-peek">
                <header class="wtp-hd">
                    <div class="rec-head wtp-hdt">
                        <DialogTitle class="rec-title" :title="template.name">{{ template.name }}</DialogTitle>
                        <Link :href="href" class="rec-ibtn" :title="__('Open Full Page')" :aria-label="__('Open Full Page')" data-test="peek-full-page"><IconExternalLink aria-hidden="true" /></Link>
                        <DialogClose class="rec-ibtn" :title="__('Close')" :aria-label="__('Close :name', { name: template.name })" data-test="peek-close"><IconX aria-hidden="true" /></DialogClose>
                    </div>
                    <DialogDescription class="wtp-meta">
                        <span class="status-chip" :class="templateStatusTone(template.status)">{{ templateStatusLabel(template.status) }}</span>
                        <span class="tchip" :class="{ 'tchip--sky': template.category === 'utility' }">{{ templateCategoryLabel(template.category) }}</span>
                        <span class="wtp-m">{{ templateFromLabel(template.from, brand) }}, {{ languages[template.language] ?? template.language }}</span>
                    </DialogDescription>
                </header>

                <div class="wtp-body">
                    <MessagePreviewCard :whatsapp="message" :channels="['whatsapp']" :fill="fill" :brand="brand">
                        <template #footer>
                            <div class="wac-foot">
                                <span class="wac-note">{{ __('Example values shown') }}</span>
                                <button type="button" class="lnk-btn" data-test="peek-phone" @click="phone = true">{{ __('Preview on Phone') }}</button>
                            </div>
                        </template>
                    </MessagePreviewCard>

                    <section class="wtp-card" data-test="peek-review">
                        <div class="wtp-ch">
                            <h3>{{ __('Meta Review') }}</h3>
                            <Link href="/change-log?area=messaging">{{ __('Change Log') }}</Link>
                        </div>
                        <ul v-if="template.status === 'rejected' || template.status === 'waiting'" class="wt-ck wt-ck--rule">
                            <li v-if="template.status === 'rejected'" class="wt-ckr wt-ckr--bad">
                                <span class="wt-cki"><IconAlertCircle aria-hidden="true" /></span>
                                <span><b>{{ __('Rejected on :day.', { day: formatDate(template.updatedOn) }) }}</b> {{ template.rejection }}</span>
                            </li>
                            <li v-else class="wt-ckr wt-ckr--warn">
                                <span class="wt-cki"><IconClock aria-hidden="true" /></span>
                                <span>
                                    <b>{{ __('Under Meta review') }}</b>
                                    {{ __('since :day (usually within 24 hours). Editing unlocks once review finishes.', { day: formatDate(template.updatedOn) }) }}
                                </span>
                            </li>
                        </ul>
                        <TemplateReviewLog :events="template.log" />
                    </section>
                </div>

                <footer class="wtp-ft">
                    <Link :href="href" class="page-btn" data-test="peek-edit">{{ template.status === 'waiting' ? __('View Full Template') : __('Edit Template') }}</Link>
                </footer>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>

    <Dialog v-model:open="phone">
        <ModalContent class="sm:max-w-[360px]">
            <ModalHeader>
                <ModalTitle>{{ __('Phone Preview') }}</ModalTitle>
                <ModalDescription class="sr-only">{{ __('The message as the member sees it on WhatsApp, with example values.') }}</ModalDescription>
            </ModalHeader>
            <WhatsappPhone v-if="template" :message="message" :header-type="template.content.header_type" :brand="brand" :fill="fill" />
        </ModalContent>
    </Dialog>
</template>
