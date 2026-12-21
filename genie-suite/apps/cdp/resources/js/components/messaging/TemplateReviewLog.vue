<script setup lang="ts">
import { computed } from 'vue';
import { __, formatDate } from '@/i18n';
import type { ReviewEvent } from '@/whatsapp';
import { templateCategoryLabel } from '@/whatsapp';

/**
 * A WhatsApp template's review log (CDP prototype v1.1 `wa-model.js` `reviewLogHtml`), newest first: each submission,
 * Meta's answer, a starter's approval and a draft not yet submitted, each with its day and who.
 */
const props = defineProps<{ events: ReviewEvent[] }>();

function line(event: ReviewEvent, first: boolean): { label: string; by: string | null; note: string | null; tone: string } {
    switch (event.kind) {
        case 'draft':
            return { label: __('Saved as draft'), by: event.by, note: __('Not submitted to Meta yet'), tone: 'muted' };
        case 'starter':
            return { label: __('Approved by Meta'), by: __('Beely starter'), note: __('Pre-approved starter template'), tone: 'good' };
        case 'approved':
            return { label: __('Approved by Meta'), by: __('Meta review'), note: null, tone: 'good' };
        case 'rejected':
            return { label: __('Rejected by Meta'), by: __('Meta review'), note: event.note, tone: 'bad' };
        default:
            return {
                label: event.kind === 'resubmitted' ? __('Submitted changes to Meta') : __('Submitted to Meta'),
                by: event.by,
                note: __('Category: :category', { category: templateCategoryLabel(event.category) }),
                // Still with Meta when it is the latest.
                tone: first ? 'warn' : 'muted',
            };
    }
}

const lines = computed(() => props.events.map((event, i) => ({ ...line(event, i === 0), on: event.on })));
</script>

<template>
    <p v-if="lines.length === 0" class="wlog-none">{{ __('No submissions yet.') }}</p>
    <ol v-else class="wlog" data-test="review-log">
        <li v-for="(one, i) in lines" :key="i" class="wlog-i" :class="`wlog-${one.tone}`">
            <div class="wlog-t">{{ one.label }}</div>
            <div class="wlog-m">{{ [formatDate(one.on), one.by].filter(Boolean).join(', ') }}</div>
            <div v-if="one.note" class="wlog-n">{{ one.note }}</div>
        </li>
    </ol>
</template>
