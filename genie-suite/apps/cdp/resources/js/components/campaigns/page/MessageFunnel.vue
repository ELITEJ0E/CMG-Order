<script setup lang="ts">
import { IconArrowRight, IconCornerDownRight } from '@tabler/icons-vue';
import { computed } from 'vue';
import TipLabel from '@/components/page/TipLabel.vue';
import { __, formatNumber, formatShare } from '@/i18n';

/**
 * From Message to Order, and an Automation's Response Rate This Month (`shell.js` `stepFunnel`, layout `columns`,
 * `pctFirst`; C63 to C67): Response Rate as its lead, then the steps, each its count, its share of the step before
 * ("99.5% of messaged") and those it lost, share first ("0.5% failed (26)"), over a bar of its share of the first.
 * Each step's name carries the KPI registry's definition, and each bar a data tip of the step by channel (`step.data`).
 * `rates: false` draws no rate lines (an Automation's only one would repeat its lead). Before anyone has ordered from
 * an open Campaign, the steps after Sent wait (pending): their name and an empty bar.
 */
export type FunnelTipRow = { key: string; label: string; value: string; sub?: boolean; na?: boolean };
export type FunnelStep = {
    key: string;
    name: string;
    count: number;
    /** The registry's definition of the step, on its name. */
    tip?: string;
    rateOf?: string;
    drop?: string;
    /** A drop that is no loss (members who ordered without the voucher): no arrow. */
    dropNeutral?: boolean;
    pending?: boolean;
    /** The bar's data tip: the step by channel. */
    data?: FunnelTipRow[];
};

const props = withDefaults(defineProps<{ steps: FunnelStep[]; lead: { value: string; label: string; tip?: string } | null; rates?: boolean }>(), { rates: true });

const top = computed(() => Math.max(props.steps[0]?.count ?? 0, 1));

const share = (part: number, whole: number): string => (whole ? formatShare(part / whole) : '—');
const lost = (index: number): number => Math.max(props.steps[index - 1].count - props.steps[index].count, 0);
</script>

<template>
    <div>
        <p v-if="lead" class="rf-lead" data-test="funnel-lead">
            <span class="rf-lv">{{ lead.value }}</span>
            <span class="rf-ll">
                <TipLabel v-if="lead.tip" :tip="lead.tip">{{ lead.label }}</TipLabel>
                <template v-else>{{ lead.label }}</template>
            </span>
        </p>
        <div class="rfc">
            <ol class="rf">
                <li v-for="(step, index) in steps" :key="step.key" class="rf-st" :data-test="`funnel-${step.key}`">
                    <span class="rf-no">{{ index + 1 }}</span>
                    <div class="rf-hd">
                        <span>
                            <TipLabel v-if="step.tip" :tip="step.tip" data-test="funnel-step-tip">{{ step.name }}</TipLabel>
                            <template v-else>{{ step.name }}</template>
                        </span>
                        <b v-if="!step.pending" class="rf-v">{{ formatNumber(step.count) }}</b>
                    </div>
                    <p v-if="!step.pending && index > 0" class="rf-ft">
                        <span v-if="rates" class="rf-ra">
                            <IconArrowRight aria-hidden="true" />
                            <span>
                                <b>{{ share(step.count, steps[index - 1].count) }}</b> {{ step.rateOf }}
                            </span>
                        </span>
                        <span v-if="step.drop" class="rf-dr" :class="{ 'rf-dn': step.dropNeutral }" data-test="funnel-drop">
                            <IconCornerDownRight v-if="!step.dropNeutral" aria-hidden="true" />
                            <span>{{ share(lost(index), steps[index - 1].count) }} {{ step.drop }} (<b>{{ formatNumber(lost(index)) }}</b>)</span>
                        </span>
                    </p>
                    <p v-else-if="index > 0" class="rf-ft" aria-hidden="true"></p>
                    <div
                        class="rf-tr"
                        :class="{ 'has-tip': step.data && !step.pending }"
                        :tabindex="step.data && !step.pending ? 0 : undefined"
                        :aria-label="step.pending ? __('Waiting for the first order') : undefined"
                        data-test="funnel-track"
                    >
                        <i v-if="!step.pending" class="rf-bar" :style="{ '--p': `${Math.min((step.count / top) * 100, 100).toFixed(1)}%` }"></i>
                        <div v-if="step.data && !step.pending" class="rf-tip" role="tooltip" data-test="funnel-data-tip">
                            <div class="rf-tip-h">{{ step.name }}</div>
                            <div v-for="row in step.data" :key="row.key" class="rf-tip-r" :class="{ sub: row.sub }">
                                <i v-if="!row.sub" aria-hidden="true"></i>
                                <span>{{ row.label }}</span>
                                <b :class="{ 'rf-na': row.na }">{{ row.value }}</b>
                            </div>
                        </div>
                    </div>
                </li>
            </ol>
        </div>
    </div>
</template>
