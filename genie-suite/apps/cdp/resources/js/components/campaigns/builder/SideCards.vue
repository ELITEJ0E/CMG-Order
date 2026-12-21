<script setup lang="ts">
import { IconChevronRight } from '@tabler/icons-vue';
import { computed, inject } from 'vue';
import type { StepKey } from '@/campaignBuilder';
import { BUILDER, goalOf, isSelfPromote, judgedOn, outletsText, placeLabel } from '@/campaignBuilder';
import { __, formatMoney, formatNumber } from '@/i18n';
import { capText, sendChannelLabel } from '@/messaging';
import { voucherTypeName } from '@/vouchers';

/**
 * The builder's side on each step but Message and Review (`sumCards`): Summary, the goal and what it tracks, the
 * Segment, the Preferred Outlet once outlets are being chosen, and the Voucher, a missing one a row that opens its step; then Reach & Cost, Will Be Messaged of the Segment
 * and the Messaging Cost, a row per channel, and who the Segment loses on the way, behind a disclosure.
 */
const { plan, page, reach, reachState, steps, go, segments, vouchers } = inject(BUILDER)!;

const promo = computed(() => isSelfPromote(plan.goal));
const goal = computed(() => goalOf(plan.goal));
const segment = computed(() => segments.value.find((one) => one.id === plan.segment_id)?.name ?? null);
const picked = computed(() => vouchers.value?.find((one) => one.id === plan.voucher_id) ?? null);
const voucher = computed(() => picked.value?.name ?? null);
// Its kind under its name (`sumCards` `vk`).
const voucherKind = computed(() => (picked.value?.type ? voucherTypeName(picked.value.type) : undefined));

type Row = { key: string; value: string | null; sub?: string; step?: StepKey };

const rows = computed<Row[]>(() => {
    const tracks = __('Tracks :what', { what: judgedOn(goal.value.judge) });

    if (promo.value) {
        return [
            { key: __('Goal'), value: goal.value.name, sub: tracks },
            { key: __('Voucher'), value: voucher.value, sub: voucherKind.value, step: 'offer' },
            { key: __('Promoted On'), value: plan.places.map(placeLabel).join(', ') || null, step: 'where' },
            { key: __('Messages Sent'), value: __('None') },
        ];
    }

    const list: Row[] = [
        { key: __('Goal'), value: goal.value.name, sub: tracks },
        { key: __('Segment'), value: segment.value, step: 'who' },
        ...(plan.goal === 'one_outlet'
            ? [{ key: __('Preferred Outlet'), value: plan.details.outlet ? outletsText(plan, page.outlets) : null, step: 'goal' as StepKey }]
            : plan.outlets !== null
              ? [{ key: __('Preferred Outlet'), value: plan.outlets.length ? outletsText(plan, page.outlets) : null, step: 'who' as StepKey }]
              : []),
        { key: __('Voucher'), value: voucher.value ?? (plan.goal === 'announcement' ? null : __('No voucher: message only')), sub: voucherKind.value },
    ];

    return list.filter((row) => row.value !== null || row.step);
});

const open = (step: StepKey | undefined): void => {
    if (step && steps.value.includes(step)) {
        go(step);
    }
};

const chosen = computed(() => page.channelOrder.filter((channel) => plan.channels.includes(channel)));

const excluded = computed(() => {
    const figures = reach.value;

    if (figures === null) {
        return [];
    }

    return [
        { key: 'consent', label: __('No Marketing Consent'), count: figures.noConsent },
        ...(figures.outletOut > 0 ? [{ key: 'outlet', label: __('Preferred Outlet Not Chosen'), count: figures.outletOut }] : []),
        ...(chosen.value.length ? [{ key: 'channel', label: __('No Chosen Channel Reaches Them'), count: figures.noChannel }] : []),
        ...(figures.overlap?.leftOut && figures.overlap.members > 0
            ? [{ key: 'recent', label: __('Sent :name in the Last 14 Days', { name: figures.overlap.sender?.name ?? __('a campaign') }), count: figures.overlap.members }]
            : []),
    ];
});

const excludedTotal = computed(() => excluded.value.reduce((sum, row) => sum + row.count, 0));

function channelCost(channel: (typeof chosen.value)[number]): string {
    if (channel === 'push') {
        return __('Free');
    }

    const cost = formatMoney(reach.value?.costBy[channel] ?? 0, 'MYR');

    return channel === 'sms' && plan.voucher_id !== null && (reach.value?.smsNoApp ?? 0) > 0
        ? __(':cost, :count without the Mobile App', { cost, count: formatNumber(reach.value!.smsNoApp) })
        : cost;
}
</script>

<template>
    <section class="card lf" data-test="summary-card">
        <div class="lf-hd">
            <div>
                <h3>{{ __('Summary') }}</h3>
                <p class="lf-cap">{{ plan.name || __('Untitled campaign') }}</p>
            </div>
        </div>
        <div class="lf-rows">
            <template v-for="row in rows" :key="row.key">
                <button v-if="row.value === null && row.step" type="button" class="lf-r fix" :title="__('Go to this step')" @click="open(row.step)">
                    <span class="lf-k">{{ row.key }}</span>
                    <span class="lf-v na">{{ __('Not set') }}<IconChevronRight :size="12" aria-hidden="true" /></span>
                </button>
                <div v-else class="lf-r">
                    <span class="lf-k">{{ row.key }}</span>
                    <span class="lf-v">{{ row.value }}<span v-if="row.sub" class="lf-s">{{ row.sub }}</span></span>
                </div>
            </template>
        </div>
    </section>

    <section v-if="!promo && plan.segment_id !== null" class="card lf" data-test="reach-card" :aria-busy="reachState === 'loading'">
        <div class="lf-hd">
            <div><h3>{{ __('Reach & Cost') }}</h3></div>
        </div>
        <p v-if="reachState === 'error'" class="form-note form-note--warn" role="status">{{ __('The Member facts could not be read just now. Try again in a moment.') }}</p>
        <template v-else-if="reach">
            <div class="lf-hero">
                <div class="lf-t">
                    <span>{{ __('Will Be Messaged') }}</span>
                    <b class="tabular-nums" data-test="reach-will">{{ chosen.length ? formatNumber(reach.will) : '—' }}</b>
                    <small class="tabular-nums">{{ __('of :count in the segment', { count: formatNumber(reach.members) }) }}</small>
                </div>
                <div class="lf-t">
                    <span>{{ __('Messaging Cost') }}</span>
                    <b class="tabular-nums" data-test="reach-cost">{{ chosen.length ? formatMoney(reach.cost, 'MYR') : '—' }}</b>
                    <small>{{ __('Excludes Discount Given') }}</small>
                </div>
            </div>
            <div v-if="chosen.length" class="lf-chs">
                <div v-for="channel in chosen" :key="channel" class="lf-ch" :data-test="`reach-${channel}`">
                    <div>
                        <span class="lf-chn">{{ sendChannelLabel(channel) }}</span>
                        <span class="lf-chd tabular-nums">{{ channelCost(channel) }}</span>
                    </div>
                    <span class="lf-chv tabular-nums">{{ __('about :count', { count: formatNumber(reach.by[channel] ?? 0) }) }}</span>
                </div>
            </div>
            <p v-else class="fld-hint">{{ __('Add a channel to see who gets it and what it costs.') }}</p>
            <details class="lf-ex">
                <summary>{{ __(':count excluded from the segment', { count: formatNumber(excludedTotal) }) }}</summary>
                <div class="lf-exb">
                    <div v-for="row in excluded" :key="row.key" class="lf-exr">
                        <span>{{ row.label }}</span>
                        <b class="tabular-nums">−{{ formatNumber(row.count) }}</b>
                    </div>
                    <p class="lf-exn">
                        {{ __(':cap per member, on every channel.', { cap: capText(page.rules.capMessages, page.rules.capDays) }) }}
                        <a href="/messaging/rules" target="_blank" rel="noopener" class="text-(--beely-blue)">{{ __('Messaging Rules') }}</a>
                    </p>
                </div>
            </details>
        </template>
        <p v-else class="fld-hint">{{ __('Counting…') }}</p>
    </section>
</template>
