<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconChevronRight } from '@tabler/icons-vue';
import AskMentions from '@/components/ask/AskMentions';
import StatusPill from '@/components/dashboard/StatusPill.vue';
import {
    PREVIEW_VISIT,
    useDetailPreview,
} from '@/composables/useDetailPreview';
import { __ } from '@/i18n';
import { answerTone, evidenceTarget } from '@/lib/ask-answer';
import type { AskAnswerData } from '@/types/generated/Ask';

/**
 * Beely's card answer (the guidelines' "Three parts in the card"): its
 * status, the Point that answers the question, two or three reasons, then
 * the outlets and items it rests on. Every outlet and item it names opens
 * that one's slide-in, from the sentences and from its Evidence row.
 */
defineProps<{
    answer: AskAnswerData;
}>();

const { previewHref } = useDetailPreview();
</script>

<template>
    <div class="ask-card">
        <StatusPill
            v-if="answer.status"
            :label="__(answer.status)"
            :tone="answerTone(answer.status)"
        />
        <p v-if="answer.point" class="ask-card-point">
            <AskMentions :text="answer.point" :evidence="answer.evidence" />
        </p>
        <ul v-if="answer.why.length" class="ask-card-why">
            <li v-for="(reason, index) in answer.why" :key="index">
                <AskMentions :text="reason" :evidence="answer.evidence" />
            </li>
        </ul>
        <div v-if="answer.evidence.length" class="ask-card-evidence">
            <h4>{{ __('Evidence') }}</h4>
            <ul>
                <li
                    v-for="(item, index) in answer.evidence"
                    :key="`${item.kind}:${item.name}:${index}`"
                >
                    <Link
                        v-if="evidenceTarget(item)"
                        :href="previewHref(evidenceTarget(item)!, item.name)"
                        v-bind="PREVIEW_VISIT"
                        class="ask-card-row"
                    >
                        <span class="ask-card-row-nm">{{ item.name }}</span>
                        <span v-if="item.value" class="ask-card-row-v">{{
                            item.value
                        }}</span>
                        <IconChevronRight
                            class="ask-card-row-go"
                            aria-hidden="true"
                        />
                    </Link>
                    <span v-else class="ask-card-row">
                        <span class="ask-card-row-nm">{{ item.name }}</span>
                        <span v-if="item.value" class="ask-card-row-v">{{
                            item.value
                        }}</span>
                    </span>
                </li>
            </ul>
        </div>
    </div>
</template>
