<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { IconArrowDownRight, IconArrowRight } from '@tabler/icons-vue';
import { computed } from 'vue';
import { changeOf } from '@/change';
import type { Change } from '@/change';
import ChangePill from '@/components/page/ChangePill.vue';
import TipLabel from '@/components/page/TipLabel.vue';
import { changeCellOf, figureCell, textCell } from '@/exportCells';
import { __, formatNumber, formatShare } from '@/i18n';
import type { FunnelPick, LifecycleTrends } from '@/types/cdp';

/**
 * The Acquisition Funnel (CDP hi-fi `shell.js` `stepFunnel`): the period's orders, then those that carried a Member;
 * and the Members who ordered, then, with the Mobile App, the App Users among them (HITL 14; `appUsers` is null
 * without it). Orders and Members are different units, so each group is scaled to its own first step.
 *
 * Compact on Member Trends' card (`lifecycle.html`): each step's count and what dropped off. Full on the funnel's own
 * page (`acquisition-funnel.html`, `full`): the groups side by side, each count with its change against the period
 * before, and under a group's second step its rate (Member Share of Orders, App Use) with its change in points. With
 * App Users each group picks (`v-model:picked`) the rate the page ranks below it. In the page's Excel export a group is
 * a section: each step's count (and change), its share of the group's first, its rate, and what dropped off.
 */
const props = defineProps<{
    funnel: LifecycleTrends['funnel'];
    /** The period before's, for the full funnel's changes; null when the first order cuts it. */
    before?: LifecycleTrends['funnel'] | null;
    full?: boolean;
}>();

const picked = defineModel<FunnelPick>('picked');
/** The groups pick only on the full funnel with App Users: without them there is one rate to rank. */
const picking = computed(() => props.full && picked.value !== undefined && props.funnel.appUsers !== null);

type Step = { name: string; tip: string; count: number; was: number | null };
/** What dropped off since the step before: how many, and what they are, with their share of that step. */
type Drop = { count: number; what: string };
type Rate = { label: string; share: string; change: Change | null };

/** A group's steps, numbered from `from`, each with its share of the group's first, its change and what dropped since the last. */
function group(key: FunnelPick, label: string, from: number, drop: string, rate: string, list: Step[]) {
    const first = list[0].count;

    return {
        key,
        label,
        steps: list.map((step, index) => {
            const prev = list[index - 1];
            const share = prev && prev.count > 0 ? step.count / prev.count : 0;
            const wasShare = prev && prev.was && step.was !== null ? step.was / prev.was : null;

            return {
                ...step,
                no: from + index,
                share: first === 0 ? 0 : step.count / first,
                change: changeOf(step.count, step.was),
                rate: prev ? ({ label: rate, share: formatShare(share), change: changeOf(prev.count > 0 ? share : null, wasShare, { rate: true }) } as Rate) : null,
                drop: prev
                    ? ({
                          count: prev.count - step.count,
                          what: __(':drop (:share of :step)', { drop, share: formatShare(prev.count === 0 ? 0 : (prev.count - step.count) / prev.count), step: prev.name }),
                      } as Drop)
                    : null,
            };
        }),
    };
}

const groups = computed(() => [
    group('orders', __('Orders'), 1, __('with no Member'), __('Member Share of Orders'), [
        {
            name: __('Total Orders'),
            tip: __('Every order in the period that was not voided, with a Member or without.'),
            count: props.funnel.orders,
            was: props.before?.orders ?? null,
        },
        { name: __('Member Orders'), tip: __('The orders in the period that carried a Member.'), count: props.funnel.memberOrders, was: props.before?.memberOrders ?? null },
    ]),
    group('people', __('Members'), 3, __('not on the app'), __('App Use'), [
        {
            name: __('Unique Members'),
            tip: __('Members who placed at least one order in the period, counted once each.'),
            count: props.funnel.members,
            was: props.before?.members ?? null,
        },
        ...(props.funnel.appUsers === null
            ? []
            : [
                  {
                      name: __('App Users'),
                      tip: __('Unique Members who also signed in to the Mobile App at least once in the chosen dates.'),
                      count: props.funnel.appUsers,
                      was: props.before?.appUsers ?? null,
                  },
              ]),
    ]),
]);

useExportSection(() =>
    groups.value.map((each) => {
        const rate = each.steps.find((step) => step.rate)?.rate;

        return {
            title: each.label,
            columns: [
                __('Step'),
                __('Count'),
                ...(props.full ? [__('Change')] : []),
                __('Share of :step', { step: each.steps[0].name }),
                ...(props.full && rate ? [rate.label, __(':rate Change', { rate: rate.label })] : []),
                __('Dropped Off'),
                '',
            ],
            rows: each.steps.map((step) => [
                textCell(step.name),
                figureCell(formatNumber(step.count)),
                ...(props.full ? [changeCellOf(step.change)] : []),
                figureCell(step.share === 1 ? '100%' : formatShare(step.share)),
                ...(props.full && rate ? [figureCell(step.rate?.share), changeCellOf(step.rate?.change)] : []),
                figureCell(step.drop ? formatNumber(step.drop.count) : null),
                textCell(step.drop?.what),
            ]),
        };
    }),
);

function pick(key: FunnelPick): void {
    if (picking.value) {
        picked.value = key;
    }
}
</script>

<template>
    <div role="group" :aria-label="__('Acquisition Funnel')" :class="{ 'step-funnels': full }" data-test="funnel">
        <div
            v-for="group in groups"
            :key="group.key"
            class="step-funnel-group"
            :class="{ 'step-funnel-group--pick': picking, 'step-funnel-group--on': picking && picked === group.key }"
            :role="picking ? 'button' : 'group'"
            :aria-label="group.label"
            :aria-pressed="picking ? picked === group.key : undefined"
            :tabindex="picking ? 0 : undefined"
            :data-test="`funnel-group-${group.key}`"
            @click="pick(group.key)"
            @keydown.enter.space.prevent="pick(group.key)"
        >
            <p class="step-funnel-label">{{ group.label }}</p>
            <ol class="step-funnel" :class="{ 'step-funnel--full': full }" :start="group.steps[0].no">
                <li v-for="step in group.steps" :key="step.no" class="step-funnel-step">
                    <span class="step-funnel-no" aria-hidden="true">{{ step.no }}</span>
                    <div class="step-funnel-head">
                        <TipLabel :tip="step.tip">{{ step.name }}</TipLabel>
                        <span class="step-funnel-figure">
                            <b class="step-funnel-value" :data-test="`funnel-${step.no}`">{{ formatNumber(step.count) }}</b>
                            <ChangePill v-if="full && step.change" :change="step.change" :data-test="`funnel-${step.no}-change`" />
                        </span>
                    </div>
                    <div class="step-funnel-track">
                        <i class="step-funnel-bar" :style="{ width: `${step.count === 0 ? 0 : Math.max(step.share * 100, 0.5)}%` }">
                            <span class="step-funnel-share" :class="step.share >= 0.2 ? 'step-funnel-share--in' : 'step-funnel-share--out'">
                                {{ step.share === 1 ? '100%' : formatShare(step.share) }}
                            </span>
                        </i>
                    </div>
                    <div v-if="step.drop" class="step-funnel-foot">
                        <p v-if="full && step.rate" class="step-funnel-drop" data-test="funnel-rate">
                            <IconArrowRight aria-hidden="true" />
                            <span>{{ step.rate.label }}: <b>{{ step.rate.share }}</b></span>
                            <ChangePill v-if="step.rate.change" :change="step.rate.change" />
                        </p>
                        <p class="step-funnel-drop">
                            <IconArrowDownRight aria-hidden="true" />
                            <span><b>{{ formatNumber(step.drop.count) }}</b> {{ step.drop.what }}</span>
                        </p>
                    </div>
                </li>
            </ol>
        </div>
    </div>
</template>
