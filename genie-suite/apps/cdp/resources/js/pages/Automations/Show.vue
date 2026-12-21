<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconBolt, IconCalendar, IconClock, IconRefresh, IconSend, IconTarget, IconTicket, IconUsers } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import { timingLabel, triggerAudience } from '@/automationBuilder';
import type { AutomationPageProps } from '@/automationPage';
import { useAutomationSwitch } from '@/automationPage';
import type { Funnel } from '@/campaignPage';
import { channelSort, dayText, previewWhatsapp, roiText, runsText, trendFigures } from '@/campaignPage';
import { automationTimingText, offerText, triggerLabel, triggerOnceText } from '@/campaigns';
import AutomationBreakdown from '@/components/automations/AutomationBreakdown.vue';
import FlowBoxes from '@/components/automations/FlowBoxes.vue';
import type { FlowBox } from '@/components/automations/FlowBoxes.vue';
import ConfirmAction from '@/components/campaigns/page/ConfirmAction.vue';
import CostRows from '@/components/campaigns/page/CostRows.vue';
import type { CostRow } from '@/components/campaigns/page/CostRows.vue';
import MessageFunnel from '@/components/campaigns/page/MessageFunnel.vue';
import type { FunnelStep, FunnelTipRow } from '@/components/campaigns/page/MessageFunnel.vue';
import RailBox from '@/components/campaigns/page/RailBox.vue';
import FigureTrendCard from '@/components/charts/FigureTrendCard.vue';
import MessagePreviewCard from '@/components/messaging/MessagePreviewCard.vue';
import Panel from '@/components/page/Panel.vue';
import RecordHead from '@/components/page/RecordHead.vue';
import SegTabs from '@/components/page/SegTabs.vue';
import { __, formatDate, formatMoney, formatNumber, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import type { SendChannel } from '@/messaging';
import { clockText, sendChannelLabel, useBrand } from '@/messaging';
import { rememberedLink } from '@/periodScope';
import { embedded } from '@/records';
import { dayPoints } from '@/trend';
import { voucherKindLabel, voucherTypeName } from '@/vouchers';

/**
 * An Automation (CDP prototype v1.1 `auto.html`, `campaign-page.js` `pageAuto` and `pageAutoNew`; K8c): the Campaign
 * page's Active Auto state. Under the head, the link row names its trigger, its Voucher when it gives one (with none,
 * nothing: a Campaign's "Message only" is not `pageAuto`'s) and the days it has run; Overview holds its trend this
 * month, Response Rate This Month and Cost and Return; Breakdown its months, channels and recent sends; Set-up its
 * Flow, read only. Before its first send, Overview only says its results come once it has sent. Beside them, the
 * rail's Automatic Schedule: when it sends, and to whom and for what a month of the trigger comes to.
 */
const props = defineProps<AutomationPageProps>();

const dash = '—';
const automation = computed(() => props.automation);
const fired = computed(() => props.automation.runs.fired);
// Without the Mobile App, every voucher part goes (v1.1 `VOU`): the link, its funnel step, Discount Given.
const hasVoucher = computed(() => props.automation.offer?.kind === 'voucher' && props.can.mobileApp);

// ---- The head's Turn Off and Turn On: off asks first.

const { ask, busy, asking, turnOff, confirm, turnOn } = useAutomationSwitch();

function flip(): void {
    if (automation.value.active) {
        turnOff({ id: automation.value.id, name: automation.value.name, voucher: hasVoucher.value });
    } else {
        turnOn(automation.value.id);
    }
}

// ---- The link row: Trigger, Voucher, Runs.

const runs = computed(() => {
    const { from } = props.automation.runs;
    const weeks = Math.max(0, Math.floor((Date.parse(props.today) - Date.parse(from)) / (7 * 86_400_000)));

    return {
        text: runsText({ from, until: null }, props.today).text,
        note: fired.value ? (weeks === 1 ? __('No end date, 1 week so far') : __('No end date, :count weeks so far', { count: weeks })) : __('Not sent yet'),
    };
});

// ---- Tabs: Breakdown splits the warehouse's figures, so it waits for them.

const figures = computed(() => props.figures);
const filled = computed(() => fired.value && figures.value !== null && !figures.value.unavailable && figures.value.asOf !== null);
const tabs = computed(() => [
    { key: 'overview', label: __('Overview') },
    ...(filled.value ? [{ key: 'breakdown', label: __('Breakdown') }] : []),
    { key: 'setup', label: __('Set-up') },
]);
const picked = ref('overview');
const tab = computed(() => (tabs.value.some((one) => one.key === picked.value) ? picked.value : 'overview'));

// ---- Overview: this month, from the warehouse as of the last Closed Day.

/** This month's days, "1 to 30 Nov". */
const days = computed(() => {
    const month = figures.value?.month;

    return month ? __(':from to :until', { from: String(Number(month.from.slice(8, 10))), until: dayText(month.until, props.today) }) : '';
});

const NONE: Funnel = { messaged: 0, orderedAfter: 0, usedVoucher: 0, optedOut: 0, responseRate: null };
const funnel = computed(() => figures.value?.funnel ?? NONE);
const result = computed(() => figures.value?.result ?? null);

/** The KPI registry's definitions (`campaign-kpis.js` REG), on the step names and the lead. */
const FUNNEL_TIPS = {
    sent: () => __('Members the message went out to on any channel, each counted once. Messages that failed are not counted.'),
    ordered: () => __('Members who ordered at least once within 14 days of being sent the message. Each member counts once.'),
    used: () => __("Members who used the campaign's voucher on an order, each counted once."),
    rate: () => __('Share of members sent the message who ordered within 14 days of it.'),
};

/**
 * Each bar's data tip: this month's sums by channel (`autoChannelAgg`). WhatsApp's deliveries this month show under its
 * Sent (v1.1 `month.delivered`), live from the app's own Deliveries; SMS and push do not report theirs.
 */
const byChannel = computed(() => {
    const split = figures.value?.byChannel;
    const keys = channelSort(Object.keys(split?.funnel ?? {}) as SendChannel[]);
    const of = (key: SendChannel): Funnel => split?.funnel[key] ?? NONE;
    const row = (key: SendChannel, value: number): FunnelTipRow => ({ key, label: sendChannelLabel(key), value: formatNumber(value) });

    return {
        sent: keys.flatMap((key) => [
            row(key, of(key).messaged),
            key === 'whatsapp'
                ? { key: `${key}-delivered`, label: __('Delivered'), value: formatNumber(figures.value?.delivered ?? 0), sub: true }
                : { key: `${key}-delivered`, label: __('Delivered'), value: __('Not reported'), sub: true, na: true },
        ]),
        ordered: keys.map((key) => row(key, of(key).orderedAfter)),
    };
});

// No rate lines (`rates: false`): Ordered After of Sent is the Response Rate the card leads with.
const steps = computed<FunnelStep[]>(() => {
    const waiting = automation.value.active && funnel.value.orderedAfter === 0;
    const rows: FunnelStep[] = [
        { key: 'sent', name: __('Sent'), tip: FUNNEL_TIPS.sent(), count: funnel.value.messaged, data: byChannel.value.sent },
        { key: 'ordered', name: __('Ordered After'), tip: FUNNEL_TIPS.ordered(), count: funnel.value.orderedAfter, drop: __('did not order'), pending: waiting, data: byChannel.value.ordered },
    ];

    if (hasVoucher.value) {
        rows.push({
            key: 'used',
            name: __('Used the Voucher'),
            tip: FUNNEL_TIPS.used(),
            count: funnel.value.usedVoucher,
            rateOf: __('of ordered'),
            drop: __('did not use it'),
            dropNeutral: true,
            pending: waiting,
            data: [{ key: 'total', label: __('Total'), value: formatNumber(funnel.value.usedVoucher) }],
        });
    }

    return rows;
});

const lead = computed(() =>
    funnel.value.responseRate !== null && funnel.value.orderedAfter > 0 ? { value: formatShare(funnel.value.responseRate), label: __('Response Rate'), tip: FUNNEL_TIPS.rate() } : null,
);

function roiRow(key: string, label: string, sub: string, roi: number | null, total = false): CostRow {
    return roi === null ? { key, label, sub, value: dash, total } : { key, label, sub, value: roiText(roi).money, percent: roiText(roi).percent, total };
}

const costRows = computed<CostRow[]>(() => {
    const r = result.value;

    if (r === null) {
        return [];
    }

    return [
        ...(hasVoucher.value
            ? [
                  { key: 'messaging', label: __('Messaging'), value: formatMoney(r.messaging_cost, 'MYR') },
                  { key: 'discount', label: __('Discount Given'), value: formatMoney(r.voucher_discount + r.cash_voucher_paid, 'MYR') },
              ]
            : []),
        { key: 'total', label: __('Total Cost'), value: formatMoney(r.cost, 'MYR'), total: true },
        { key: 'sales', label: __('Attributable Sales'), value: formatMoney(r.sales, 'MYR') },
        roiRow('roi', __('Overall ROI'), __('Net return on total cost'), r.roi, true),
        ...(r.messaging_cost > 0 && r.sales > 0 ? [roiRow('messaging-roi', __('Messaging ROI'), __('On messaging cost only'), (r.sales - r.messaging_cost) / r.messaging_cost)] : []),
    ];
});

const trendFigureList = computed(() => {
    const all = trendFigures(figures.value?.trend ?? [], {
        sales: __('Sales on orders credited to its sends this month, so far.'),
        messaged: __('Members a message went out to this month, each once, so far.'),
        rate: __('Members who ordered after a message, of those messaged this month, so far.'),
        roi: __('What each RM 1 of cost returned this month, so far.'),
    });

    return [all.sales, all.messaged, all.rate, all.roi];
});
const trendPoints = computed(() => dayPoints((figures.value?.trend ?? []).map((d) => d.date)));

// ---- Set-up: the Flow, read only.

const outletsText = computed(() => {
    const total = props.outlets.length;
    const chosen = props.plan.outlets;

    return chosen === null || chosen.length === total ? __('All :count outlets', { count: formatNumber(total) }) : __(':count of :total outlets', { count: formatNumber(chosen.length), total: formatNumber(total) });
});

const offer = computed(() => {
    const shown = props.automation.offer;

    return shown === null || (shown.kind === 'voucher' && !hasVoucher.value) ? __('No voucher: message only') : offerText(shown);
});

/** Under the Offer and in its link's tip, the Voucher's kind as staff name it (v1.1 `X.VOUCHERS[v].kind`). */
const voucherKind = computed(() => {
    const voucher = props.automation.offer?.voucher;

    return voucher?.type ? voucherTypeName(voucher.type) : voucher?.kind ? voucherKindLabel(voucher.kind) : undefined;
});

const flow = computed<FlowBox[]>(() => [
    { key: 'trigger', icon: IconBolt, label: __('Trigger'), step: null, value: triggerLabel(automation.value.trigger) },
    { key: 'wait', icon: IconClock, label: __('Wait'), step: null, value: timingLabel(props.plan) },
    { key: 'who', icon: IconUsers, label: __('Who'), step: null, value: triggerAudience(automation.value.trigger), sub: outletsText.value },
    { key: 'offer', icon: IconTicket, label: __('Offer'), step: null, value: offer.value, sub: hasVoucher.value ? voucherKind.value : undefined },
    {
        key: 'message',
        icon: IconSend,
        label: __('Message'),
        step: null,
        value: props.plan.channels.length ? '' : null,
        sub: props.plan.channels.includes('whatsapp') ? __('Template: :name', { name: props.template ?? __('Not set') }) : undefined,
    },
    { key: 'tracks', icon: IconTarget, label: __('Tracks'), step: null, value: __('Ordered After, within 14 days') },
]);
const flowChannels = computed(() => props.channelOrder.map((channel) => ({ channel, on: props.plan.channels.includes(channel), value: '' })));

// ---- The rail's Automatic Schedule.

/** When, on one line: the words the link row's Trigger already says are left out (`railTiming`). */
const when = computed(() => {
    const { trigger, timing, timing_value: value, send_set: set, send_at: at } = props.plan;

    if (trigger === null || timing === null) {
        return dash;
    }

    const count = value ?? 0;
    const text =
        timing === 'days_after'
            ? count === 1
                ? __('1 day after')
                : __(':count days after', { count })
            : timing === 'days_before'
              ? count === 1
                  ? __('1 day before')
                  : __(':count days before', { count })
              : timing === 'within'
                ? __('Within :percent%', { percent: count })
                : automationTimingText(trigger, timing, value);

    return set && at && timing !== 'right_away' && timing !== 'within' ? __(':timing, at :time', { timing: text, time: clockText(at) }) : text;
});

// ---- The slide-in (`campaign-page.js` `embedBody`): one column; the Automatic Schedule only on Overview, after its
// cards; Set-up ends with the message it sends (`rail2`, C79).

const brand = useBrand();
const previewChannels = computed(() => props.channelOrder.filter((channel) => props.plan.channels.includes(channel)));

function fill(key: string): string | null {
    if (key === 'voucher_name') {
        return hasVoucher.value ? (props.automation.offer?.voucher?.name ?? null) : null;
    }

    if (props.plan.fills[key]?.source === 'text') {
        return props.plan.fills[key].text || null;
    }

    return props.blanks.find((blank) => blank.key === key)?.example ?? null;
}

const fallback = (key: string): string | null => props.plan.fills[key]?.fallback || null;
const railShown = computed(() => !embedded || tab.value === 'overview');

/** About a month's Members, to the nearest 10, as the prototype rounds it. */
const monthly = computed(() => (props.schedule ? Math.round(props.schedule.members / 10) * 10 : null));
</script>

<template>
    <CdpLayout :title="__('Automation')" back-href="/automations" :trail="{ list: __('All Automations'), href: '/automations', kind: __('Automation'), tile: 'auto', icon: IconRefresh, name: automation.name }">
        <RecordHead :name="automation.name" kind="auto" :icon="IconRefresh" name-test="automation-name">
            <template #chips>
                <span class="tchip">{{ __('Automation') }}</span>
                <span class="status-chip" :class="{ 'status-chip--good': automation.active }" data-test="automation-status">{{ automation.active ? __('On') : __('Off') }}</span>
            </template>
            <template v-if="can.manage" #actions>
                <Link :href="`/automations/${automation.id}/build`" class="page-btn page-btn--sec" data-test="edit">{{ __('Edit') }}</Link>
                <button type="button" class="page-btn page-btn--sec" :disabled="busy" :data-test="automation.active ? 'turn-off' : 'turn-on'" @click="flip">
                    {{ automation.active ? __('Turn Off') : __('Turn On') }}
                </button>
            </template>
            <template #links>
                <Link :href="`/automations?trigger=${automation.trigger}`" class="k-auto" :title="__('Filter All Automations by this trigger')" :data-label="__('Trigger')" data-test="trigger-link"><IconBolt aria-hidden="true" /><span>{{ triggerLabel(automation.trigger) }}</span></Link>
                <template v-if="hasVoucher && automation.offer?.voucher">
                    <Link
                        v-if="can.vouchers"
                        :href="rememberedLink(`/vouchers/${automation.offer.voucher.id}`)"
                        class="k-vch"
                        :title="voucherKind ? __('Open voucher (:kind)', { kind: voucherKind }) : __('Open voucher')"
                        :data-label="__('Voucher')"
                        data-test="voucher-link"
                        ><IconTicket aria-hidden="true" /><span>{{ automation.offer.voucher.name }}</span></Link
                    >
                    <span v-else class="k-vch" :title="voucherKind ? __('Voucher: :kind', { kind: voucherKind }) : __('Voucher')" :data-label="__('Voucher')"><IconTicket aria-hidden="true" />{{ automation.offer.voucher.name }}</span>
                </template>
                <span :title="runs.note" :data-label="__('Runs')" data-test="runs"><IconCalendar aria-hidden="true" />{{ runs.text }}</span>
            </template>
            <template #tabs>
                <SegTabs :model-value="tab" :tabs="tabs" :label="__('Automation')" class="self-start" @update:model-value="picked = $event" />
            </template>
        </RecordHead>

        <div class="rec-cols">
            <div class="rec-main">
                <template v-if="tab === 'setup'">
                    <Panel :title="__('Set-up')" data-test="setup">
                        <FlowBoxes :boxes="flow" :channels="flowChannels" mode="read" />
                        <p class="mt-3 text-(length:--fs-sm) text-(--ink2)" data-test="once-rule">
                            <b>{{ __('Once per Member:') }}</b> {{ triggerOnceText(automation.trigger) }}
                        </p>
                    </Panel>
                    <MessagePreviewCard
                        v-if="embedded && previewChannels.length"
                        :whatsapp="plan.channels.includes('whatsapp') ? previewWhatsapp(preview) : null"
                        :sms="plan.channels.includes('sms') ? plan.sms_body : null"
                        :push="plan.channels.includes('push') ? { title: plan.push_title ?? '', body: plan.push_body ?? '' } : null"
                        :channels="previewChannels"
                        :fill="fill"
                        :fallback="fallback"
                        :title="__('Preview')"
                        :brand="brand"
                        :sms-from="smsFrom"
                    />
                </template>

                <AutomationBreakdown v-else-if="tab === 'breakdown' && figures" :figures="figures" :recent="recent" :days="days" />

                <!-- Before its first send: nothing to show yet. -->
                <Panel v-else-if="!fired" :title="__('Results')" data-test="results-pending">
                    <p class="rail-p">{{ __('Results update once it has sent.') }}</p>
                </Panel>

                <template v-else>
                    <p v-if="figures?.unavailable" class="data-tbl-empty" data-test="figures-unavailable">{{ __('Results cannot be read just now. Try again shortly.') }}</p>
                    <p v-else-if="!filled" class="rail-p" data-test="figures-pending">{{ __('Results fill in after the first Closed Day.') }}</p>
                    <template v-else>
                        <p class="rail-p" data-test="figures-as-of">{{ __('Results as of :date, the last Closed Day.', { date: formatDate(figures!.asOf!) }) }}</p>

                        <FigureTrendCard
                            v-if="trendPoints.length >= 2"
                            :title="__('Automation Trend')"
                            :description="days"
                            :figures="trendFigureList"
                            :points="trendPoints"
                            :empty="__('No orders yet.')"
                            data-test="automation-trend"
                        />

                        <Panel :title="__('Response Rate This Month')" :description="__('Opted-in members tracked within 14 days of a campaign message')" data-test="message-funnel">
                            <MessageFunnel v-if="funnel.messaged > 0" :steps="steps" :lead="lead" :rates="false" />
                            <p v-else class="rail-p">{{ __('Members it messages this month show here.') }}</p>
                        </Panel>

                        <Panel :title="__('Cost and Return')" :description="costRows.length ? __(':days, includes organic orders within 14 days', { days }) : undefined" data-test="cost-return">
                            <CostRows v-if="costRows.length" :rows="costRows" />
                            <p v-else class="rail-p">{{ __('Cost and return fill in once it sends this month.') }}</p>
                        </Panel>
                    </template>
                </template>
            </div>

            <aside v-if="railShown" class="rec-rail" :aria-label="__('Action rail')">
                <RailBox :title="__('Automatic Schedule')" :sub="automation.active ? undefined : __('Paused. No messages will send while turned off.')" data-test="automatic-schedule">
                    <dl class="rail-rows">
                        <div>
                            <dt>{{ __('When') }}</dt>
                            <dd data-test="schedule-when">{{ when }}</dd>
                        </div>
                        <div v-if="monthly !== null">
                            <dt>{{ __('To') }}</dt>
                            <dd data-test="schedule-to">{{ __('about :count a month', { count: formatNumber(monthly) }) }}</dd>
                        </div>
                        <div v-if="schedule">
                            <dt>{{ __('Cost') }}</dt>
                            <dd data-test="schedule-cost">{{ __('about :cost a month', { cost: formatMoney(schedule.cost, 'MYR') }) }}</dd>
                        </div>
                    </dl>
                </RailBox>
            </aside>
        </div>

        <ConfirmAction
            v-if="ask"
            :open="asking !== null"
            :title="ask.title"
            :description="ask.description"
            :keep="__('Keep On')"
            :action="__('Turn Off')"
            :busy="busy"
            test-id="turn-off"
            @update:open="(value) => !value && (asking = null)"
            @confirm="confirm"
        />
    </CdpLayout>
</template>
