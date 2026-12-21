<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconAlertCircle, IconCircleCheck } from '@tabler/icons-vue';
import { computed } from 'vue';
import type { BuilderOutlet, CampaignPlan, Reach, StepKey } from '@/campaignBuilder';
import { goalOf, outletsText, placeLabel, stepLabel, stepOfField, stepsFor, whenText } from '@/campaignBuilder';
import type { CampaignRecord } from '@/campaignPage';
import Panel from '@/components/page/Panel.vue';
import { __, formatNumber } from '@/i18n';
import { sendChannelLabel } from '@/messaging';
import { voucherTypeName } from '@/vouchers';

/**
 * A draft's Set So Far (`campaign-page.js` `pageDraft`): a row a builder step, its value, or Not set with the step that
 * sets it; once nothing is missing, a note that Review in the builder creates it. The Voucher row names its kind
 * under it, and goes without the Mobile App (v1.1 `APP`).
 */
const props = defineProps<{
    campaign: CampaignRecord;
    plan: CampaignPlan;
    problems: Record<string, string>;
    estimate: Reach | null;
    outlets: BuilderOutlet[];
    template: string | null;
    manage: boolean;
    mobileApp: boolean;
}>();

const steps = computed(() => stepsFor(props.plan.goal).filter((step) => step !== 'review' && (step !== 'offer' || props.mobileApp)));
const missing = computed(() => new Set(Object.keys(props.problems).map((field) => stepOfField(field, props.plan.goal))));

function valueOf(step: StepKey): string {
    const plan = props.plan;

    switch (step) {
        case 'goal':
            return goalOf(plan.goal).name;
        case 'who':
            return [
                props.campaign.segment?.name ?? __('Not set'),
                props.estimate ? __('about :count members', { count: formatNumber(props.estimate.will) }) : null,
                outletsText(plan, props.outlets),
            ]
                .filter(Boolean)
                .join(', ');
        case 'offer':
            return props.campaign.voucher?.name ?? __('No voucher: message only');
        case 'message':
            return [plan.channels.map(sendChannelLabel).join(', '), props.template ? __('Template: :name', { name: props.template }) : null].filter(Boolean).join('. ');
        case 'when':
            return whenText(plan);
        case 'where':
            return plan.places.map(placeLabel).join(', ');
        default:
            return '';
    }
}

const rows = computed(() =>
    steps.value.map((step) => ({
        step,
        label: step === 'offer' ? __('Voucher') : step === 'where' ? __('Promoted On') : stepLabel(step),
        missing: missing.value.has(step),
        value: valueOf(step),
        sub: step === 'offer' && props.campaign.voucher?.type ? voucherTypeName(props.campaign.voucher.type) : null,
        number: stepsFor(props.plan.goal).indexOf(step) + 1,
    })),
);
</script>

<template>
    <Panel :title="__('Set So Far')" data-test="set-so-far">
        <div class="flex flex-col gap-3">
            <div v-if="missing.size === 0" class="psr" data-test="draft-complete">
                <div class="psr-r psr-pos">
                    <span class="psr-i"><IconCircleCheck :size="16" aria-hidden="true" /></span>
                    <div class="psr-t">
                        <span>{{ __('All required steps complete. Open Review in the builder to create it.') }}</span>
                    </div>
                </div>
            </div>
            <div class="review-box">
                <template v-for="row in rows" :key="row.step">
                    <Link
                        v-if="row.missing && manage"
                        :href="`/campaigns/${campaign.id}/build?step=${row.number - 1}`"
                        class="review-row row-link"
                        :data-test="`draft-row-${row.step}`"
                    >
                        <span class="review-k">{{ row.label }}</span>
                        <span class="review-miss"><IconAlertCircle :size="14" aria-hidden="true" />{{ __('Not set') }}</span>
                        <span class="review-go">{{ __('Step :n', { n: row.number }) }}</span>
                    </Link>
                    <div v-else class="review-row" :data-test="`draft-row-${row.step}`">
                        <span class="review-k">{{ row.label }}</span>
                        <span v-if="row.missing" class="review-miss"><IconAlertCircle :size="14" aria-hidden="true" />{{ __('Not set') }}</span>
                        <span v-else class="review-v">
                            {{ row.value }}
                            <span v-if="row.sub" class="rv-s block" data-test="draft-row-sub">{{ row.sub }}</span>
                        </span>
                    </div>
                </template>
            </div>
        </div>
    </Panel>
</template>
