<script setup lang="ts">
import { Link, router, usePoll } from '@inertiajs/vue3';
import { IconAlertCircle, IconBrandInstagram, IconCalendar, IconChartPie, IconMessage, IconRefresh, IconSpeakerphone, IconTicket } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import { goalOf, isSelfPromote, outletsText, placeLabel, readinessChecks, readinessSummary, stepOfField, stepsFor, daypartLabel, daysText } from '@/campaignBuilder';
import type { CampaignPageProps, CampaignSend, Funnel } from '@/campaignPage';
import { campaignStatusLabel, campaignStatusTone, previewWhatsapp, campaignTypeLabel, channelSort, clockOf, dayOf, goalDefinition, momentText, roiText, runsText, sendName, trendFigures } from '@/campaignPage';
import CampaignTestDialog from '@/components/campaigns/CampaignTestDialog.vue';
import CampaignBreakdown from '@/components/campaigns/page/CampaignBreakdown.vue';
import ConfirmAction from '@/components/campaigns/page/ConfirmAction.vue';
import CostRows from '@/components/campaigns/page/CostRows.vue';
import type { CostRow } from '@/components/campaigns/page/CostRows.vue';
import DraftSoFar from '@/components/campaigns/page/DraftSoFar.vue';
import FollowUpDialog from '@/components/campaigns/page/FollowUpDialog.vue';
import GoalResultCard from '@/components/campaigns/page/GoalResultCard.vue';
import LiveSendCard from '@/components/campaigns/page/LiveSendCard.vue';
import MessageFunnel from '@/components/campaigns/page/MessageFunnel.vue';
import type { FunnelStep, FunnelTipRow } from '@/components/campaigns/page/MessageFunnel.vue';
import PromotionSpendDialog from '@/components/campaigns/page/PromotionSpendDialog.vue';
import RailBox from '@/components/campaigns/page/RailBox.vue';
import ReadinessRows from '@/components/campaigns/page/ReadinessRows.vue';
import FigureTrendCard from '@/components/charts/FigureTrendCard.vue';
import type { TrendFigure } from '@/components/charts/FigureTrendCard.vue';
import MessagePreviewCard from '@/components/messaging/MessagePreviewCard.vue';
import Panel from '@/components/page/Panel.vue';
import RecordHead from '@/components/page/RecordHead.vue';
import SegTabs from '@/components/page/SegTabs.vue';
import { __, formatDate, formatMoney, formatNumber, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { clockText, sendChannelLabel, useBrand } from '@/messaging';
import { rememberedLink } from '@/periodScope';
import { embedded, isPlainClick, openRecord } from '@/records';
import { dayPoints } from '@/trend';
import { voucherTypeName } from '@/vouchers';

/**
 * A Campaign (CDP prototype v1.1 `campaign.html`, `campaign-page.js`; K6), drawn by its state: a draft's Set So Far;
 * a scheduled Campaign's Pre-Send Readiness and its First Message; a self-promote Campaign's code results; an
 * announcement's Delivery; and a Campaign sending or sent, with its trend, From Message to Order, Cost and Return and
 * Breakdown. Under the head, the link row names what it is; beside the main column, the rail holds the send going
 * out, what is next and Next Step.
 */
const props = defineProps<CampaignPageProps>();

const brand = useBrand();
const dash = '—';

const status = computed(() => props.campaign.status);
const open = computed(() => status.value === 'running' || status.value === 'paused');
const paused = computed(() => status.value === 'paused');
const promo = computed(() => props.campaign.timing === 'self_promote' || isSelfPromote(props.campaign.goal));
const started = computed(() => props.sends.some((send) => send.status === 'sending' || send.status === 'sent'));
// Without the Mobile App, every voucher part goes (v1.1 `VOU`, `APP`): the link, its funnel step, Discount Given.
const hasVoucher = computed(() => props.campaign.voucher !== null && props.can.mobileApp);
const kind = computed<'draft' | 'scheduled' | 'promo' | 'announce' | 'campaign'>(() => {
    if (status.value === 'draft') {
        return 'draft';
    }

    if (promo.value) {
        return 'promo';
    }

    if (!started.value && status.value === 'scheduled') {
        return 'scheduled';
    }

    return props.campaign.goal === 'announcement' ? 'announce' : 'campaign';
});

// ---- The sends: the one going out (watched every 3 seconds while it goes), the next, and the last.

const live = computed(() => props.sends.find((send) => send.status === 'sending') ?? null);
const next = computed(() => props.sends.find((send) => send.status === 'scheduled') ?? null);
const done = computed(() => props.sends.filter((send) => send.status === 'sent'));
const last = computed(() => done.value.at(-1) ?? null);

const { start, stop } = usePoll(3000, { only: ['sends'] }, { autoStart: false });

watch(live, (sending) => (sending ? start() : stop()), { immediate: true });

/** What a send has added up to, live from the app's Deliveries. */
const totals = computed(() =>
    props.sends.reduce(
        (sum, send) => ({
            sent: sum.sent + (send.counts?.sent ?? 0),
            whatsappSent: sum.whatsappSent + (send.counts?.whatsappSent ?? 0),
            whatsappDelivered: sum.whatsappDelivered + (send.counts?.whatsappDelivered ?? 0),
            cost: sum.cost + (send.counts?.cost ?? 0),
        }),
        { sent: 0, whatsappSent: 0, whatsappDelivered: 0, cost: 0 },
    ),
);

/** The next send's likely size and cost: the sends so far, on average. */
const nextGuess = computed(() => {
    const counted = done.value.filter((send) => send.recipients !== null);

    if (counted.length === 0) {
        return null;
    }

    return {
        members: Math.round(counted.reduce((sum, send) => sum + (send.recipients ?? 0), 0) / counted.length),
        cost: Math.round(counted.reduce((sum, send) => sum + (send.counts?.cost ?? 0), 0) / counted.length),
    };
});

// ---- The head's actions and the rail's.

const busy = ref(false);
const visiting = { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) };

function post(action: 'pause' | 'resume' | 'end' | 'cancel'): void {
    router.post(`/campaigns/${props.campaign.id}/${action}`, {}, { ...visiting, onSuccess: () => (asking.value = null) });
}

/** The actions that ask first (`endCampaign`, `cancelSend`; Delete Draft), in the prototype's words. */
const asking = ref<'end' | 'cancel' | 'delete' | null>(null);
const queued = computed(() => props.sends.reduce((sum, send) => sum + (send.counts?.queued ?? 0) + (send.counts?.held ?? 0), 0));
const asks = computed(() => ({
    end: {
        title: __('End this campaign?'),
        description: [
            hasVoucher.value ? __('No more sends go out and its voucher is no longer given out.') : __('No more sends go out.'),
            queued.value ? __('The :count messages still queued are not sent; messages already sent still arrive.', { count: formatNumber(queued.value) }) : '',
            hasVoucher.value ? __('Vouchers already sent stay valid until they expire.') : '',
        ]
            .filter(Boolean)
            .join(' '),
        keep: __('Keep Running'),
        action: __('End Campaign'),
        go: () => post('end'),
    },
    cancel: {
        title: __('Cancel this send?'),
        description: __('Nothing has gone out yet. The campaign goes back to Drafts so you can change it and schedule it again.'),
        keep: __('Keep It'),
        action: __('Cancel Send'),
        go: () => post('cancel'),
    },
    delete: {
        title: __('Delete this draft?'),
        description: __(':name and what it has set so far are deleted. This cannot be undone.', { name: props.campaign.name }),
        keep: __('Keep It'),
        action: __('Delete Draft'),
        go: () => router.delete(`/campaigns/${props.campaign.id}/draft`, visiting),
    },
}));
const asked = computed(() => (asking.value === null ? null : asks.value[asking.value]));

/** Edit, and Edit Next Message at the Message step (K6c). */
const editHref = computed(() => `/campaigns/${props.campaign.id}/build`);
const editNextHref = computed(() => `/campaigns/${props.campaign.id}/build?step=${Math.max(0, stepsFor(props.campaign.goal).indexOf('message'))}`);

const copyHref = computed(() => `/campaigns/build?copy=${props.campaign.id}`);

// ---- Tabs.

const tabs = computed(() => {
    switch (kind.value) {
        case 'draft':
            return [];
        case 'scheduled':
        case 'promo':
            return [
                { key: 'overview', label: __('Overview') },
                { key: 'setup', label: __('Set-up') },
            ];
        case 'announce':
            return [
                { key: 'overview', label: __('Overview') },
                ...(channels.value.length > 1 && !pending.value ? [{ key: 'breakdown', label: __('Breakdown') }] : []),
                { key: 'setup', label: __('Set-up') },
            ];
        default:
            // Breakdown splits the warehouse's figures, so it waits for them.
            return [
                { key: 'overview', label: __('Overview') },
                ...(pending.value ? [] : [{ key: 'breakdown', label: __('Breakdown') }]),
                { key: 'setup', label: __('Set-up') },
            ];
    }
});
const picked = ref('overview');
const tab = computed(() => (tabs.value.some((one) => one.key === picked.value) ? picked.value : 'overview'));

// ---- The link row: Goal, Segment (or Promoted On), Voucher, Runs.

const goal = computed(() => goalOf(props.campaign.goal));
const definition = computed(() => goalDefinition(props.campaign, (id) => props.outlets.find((outlet) => outlet.id === id)?.name ?? id));
const runs = computed(() => (props.campaign.runs ? runsText(props.campaign.runs, props.today) : null));
/** The links' tips, as v1.1's `linkCell` words them: what the link does, and its note. */
const segmentTip = computed(() => {
    const members = props.campaign.segment?.members;

    return members == null ? __('Open segment') : __('Open segment (:members)', { members: members === 1 ? __('1 member') : __(':count members', { count: formatNumber(members) }) });
});
const voucherKind = computed(() => (props.campaign.voucher?.type ? voucherTypeName(props.campaign.voucher.type) : null));
const channels = computed(() => channelSort((props.sends.filter((send) => !send.followUp).at(-1)?.channels ?? props.plan.channels) as CampaignPageProps['channelOrder']));

// ---- Overview: figures from the warehouse, as of the last Closed Day.

const figures = computed(() => props.figures);
const result = computed(() => figures.value?.result ?? null);
const NONE: Funnel = { messaged: 0, orderedAfter: 0, usedVoucher: 0, optedOut: 0, responseRate: null };
const funnel = computed(() => figures.value?.funnel ?? NONE);
const failed = computed(() =>
    Object.values(figures.value?.failures ?? {}).reduce((sum, reasons) => sum + Object.values(reasons).reduce((one, count) => one + count, 0), 0),
);
// The first message's day once one went out, or a self-promote Campaign's first day once it starts: until that day
// closes, the warehouse has nothing of this Campaign's to show.
const firstDay = computed(() => {
    if (promo.value) {
        return props.campaign.runs && props.campaign.runs.from <= props.today ? props.campaign.runs.from : null;
    }

    const started = props.sends.map((send) => send.startedAt).filter((at): at is string => at !== null).sort()[0];

    return started ? dayOf(started) : null;
});
const unclosed = computed(() => firstDay.value !== null && (figures.value?.asOf ?? '') < firstDay.value);
/** What the page waits on before the warehouse has figures for it: a day to close, or its first message's day. */
const pending = computed(() => {
    if (!figures.value || figures.value.unavailable || (figures.value.asOf !== null && !unclosed.value)) {
        return null;
    }

    return firstDay.value
        ? promo.value
            ? __('Results fill in once :date, its first day, closes.', { date: formatDate(firstDay.value) })
            : __('Results fill in once :date, the day of the first message, closes.', { date: formatDate(firstDay.value) })
        : __('Results fill in after the first Closed Day.');
});

/** The KPI registry's definitions (`campaign-kpis.js` REG), on From Message to Order's step names and its lead. */
const FUNNEL_TIPS = {
    messaged: () => __('Consented members this campaign messaged, each counted once however many sends reached them.'),
    sent: () => __('Members the message went out to on any channel, each counted once. Messages that failed are not counted.'),
    ordered: () => __('Members who ordered at least once within 14 days of being sent the message. Each member counts once.'),
    used: () => __("Members who used the campaign's voucher on an order, each counted once."),
    rate: () => __('Share of members sent the message who ordered within 14 days of it.'),
};

/** Each bar's data tip: the Breakdown's sums by channel (`channelAgg`), WhatsApp's deliveries under its Sent. */
const byChannel = computed(() => {
    const split = figures.value?.byChannel;
    const keys = channelSort(Object.keys(split?.funnel ?? {}) as CampaignPageProps['channelOrder']);
    const failedOn = (key: string): number => Object.values(figures.value?.failures?.[key] ?? {}).reduce((sum, count) => sum + count, 0);
    const row = (key: string, value: number): FunnelTipRow => ({ key, label: sendChannelLabel(key as CampaignPageProps['channelOrder'][number]), value: formatNumber(value) });
    const of = (key: string): Funnel => split?.funnel[key] ?? NONE;

    return {
        messaged: keys.map((key) => row(key, of(key).messaged + failedOn(key))),
        sent: keys.flatMap((key) => [
            row(key, of(key).messaged),
            key === 'whatsapp'
                ? { key: `${key}-delivered`, label: __('Delivered'), value: formatNumber(totals.value.whatsappDelivered), sub: true }
                : { key: `${key}-delivered`, label: __('Delivered'), value: __('Not reported'), sub: true, na: true },
        ]),
        ordered: keys.map((key) => row(key, of(key).orderedAfter)),
        used: keys.map((key) => row(key, of(key).usedVoucher)),
    };
});

const steps = computed<FunnelStep[]>(() => {
    const waiting = open.value && funnel.value.orderedAfter === 0;
    const tips = byChannel.value;
    // Members Messaged counts each Member a message went out to, once; those whose message failed are added to it, so
    // Sent is its share. A failed message is counted per message, near enough one a Member a send.
    const rows: FunnelStep[] = [
        { key: 'messaged', name: __('Members Messaged'), tip: FUNNEL_TIPS.messaged(), count: funnel.value.messaged + failed.value, data: tips.messaged },
        { key: 'sent', name: __('Sent'), tip: FUNNEL_TIPS.sent(), count: funnel.value.messaged, rateOf: __('of messaged'), drop: __('failed'), data: tips.sent },
        { key: 'ordered', name: __('Ordered After'), tip: FUNNEL_TIPS.ordered(), count: funnel.value.orderedAfter, rateOf: __('of sent'), drop: __('did not order'), pending: waiting, data: tips.ordered },
    ];

    if (hasVoucher.value) {
        const used = tips.used.length ? tips.used : [{ key: 'total', label: __('Total'), value: formatNumber(funnel.value.usedVoucher) }];
        rows.push({ key: 'used', name: __('Used the Voucher'), tip: FUNNEL_TIPS.used(), count: funnel.value.usedVoucher, rateOf: __('of ordered'), drop: __('did not use it'), dropNeutral: true, pending: waiting, data: used });
    }

    return rows;
});

const lead = computed(() =>
    funnel.value.responseRate !== null && funnel.value.orderedAfter > 0 ? { value: formatShare(funnel.value.responseRate), label: __('Response Rate'), tip: FUNNEL_TIPS.rate() } : null,
);

function roiRow(key: string, label: string, sub: string, roi: number | null, total = false): CostRow {
    return roi === null ? { key, label, sub, value: dash, total } : { key, label, sub, value: roiText(roi).money, percent: roiText(roi).percent, total };
}

const promotionSpend = computed(() => props.campaign.promotionSpend ?? 0);
/** A self-promote Campaign's new Members, its Goal Result's figure when the goal counts members (v1.1 `c.head.after`). */
const newMembers = computed(() => (figures.value?.goal?.unit === 'members' ? (figures.value.goal.figure ?? 0) : 0));
const promotionRow = computed<CostRow>(() => ({ key: 'promotion', label: __('Promotion Spend'), value: promotionSpend.value ? formatMoney(promotionSpend.value, 'MYR') : dash }));

const costRows = computed<CostRow[]>(() => {
    const r = result.value;

    if (r === null) {
        return [];
    }

    if (kind.value === 'promo') {
        // Its cost and ROI count its Promotion Spend already (Results::campaignPage).
        const cost = r.cost;
        const roi = r.roi;

        return [
            ...(hasVoucher.value ? [{ key: 'discount', label: __('Discount Given'), value: formatMoney(r.voucher_discount + r.cash_voucher_paid, 'MYR') }] : []),
            promotionRow.value,
            { key: 'total', label: __('Total Cost'), value: formatMoney(cost, 'MYR'), total: true },
            ...(newMembers.value && cost ? [{ key: 'per-new-member', label: __('Cost per New Member'), value: formatMoney(Math.round(cost / newMembers.value), 'MYR') }] : []),
            ...(r.sales ? [{ key: 'sales', label: __('Attributable Sales'), value: formatMoney(r.sales, 'MYR') }] : []),
            ...(cost > 0 ? [roiRow('roi', __('Overall ROI'), __('Net return on total cost'), roi, true)] : []),
            ...(promotionSpend.value && r.sales ? [roiRow('promotion-roi', __('Promotion ROI'), __('On promotion spend only'), (r.sales - promotionSpend.value) / promotionSpend.value)] : []),
        ];
    }

    const ordered = funnel.value.orderedAfter > 0 || r.orders > 0;

    return [
        { key: 'messaging', label: __('Messaging'), value: formatMoney(r.messaging_cost, 'MYR') },
        ...(hasVoucher.value ? [{ key: 'discount', label: __('Discount Given'), value: formatMoney(r.voucher_discount + r.cash_voucher_paid, 'MYR') }] : []),
        { key: 'total', label: __('Total Cost'), value: formatMoney(r.cost, 'MYR'), total: true },
        ...(ordered
            ? [
                  { key: 'sales', label: __('Attributable Sales'), value: formatMoney(r.sales, 'MYR') },
                  roiRow('roi', __('Overall ROI'), __('Net return on total cost'), r.roi, true),
                  ...(r.messaging_cost > 0 && r.sales > 0 ? [roiRow('messaging-roi', __('Messaging ROI'), __('On messaging cost only'), (r.sales - r.messaging_cost) / r.messaging_cost)] : []),
              ]
            : []),
    ];
});

const costed = computed(() => (result.value?.cost ?? 0) > 0 || kind.value === 'promo');
// Before its results, a self-promote Campaign's card still shows its Promotion Spend, to set.
const costFilled = computed(() => !pending.value && costed.value && costRows.value.length > 0);
const shownCostRows = computed(() => (costFilled.value ? costRows.value : kind.value === 'promo' ? [promotionRow.value] : []));
const costSub = computed(() => {
    if (kind.value === 'promo') {
        return __('Orders that used the code, includes organic orders');
    }

    return funnel.value.orderedAfter > 0 || (result.value?.orders ?? 0) > 0 ? __('All sends, includes organic orders within 14 days') : undefined;
});

const trendFigureList = computed<TrendFigure[]>(() => {
    const days = figures.value?.trend ?? [];
    const lastDay = days.at(-1);
    const all = trendFigures(days, {
        sales: __('Sales on orders credited to the campaign, so far.'),
        messaged: __('Members a message went out to, each once, so far.'),
        rate: __('Members who ordered after a message, of those messaged, so far.'),
        roi: __('What each RM 1 of cost returned, so far.'),
    });

    if (kind.value === 'promo') {
        const used = { key: 'used', label: __('Vouchers Used'), tip: __('Orders that used the code, so far.'), value: lastDay ? formatNumber(lastDay.orders) : dash, change: null, series: days.map((d) => d.orders) };

        // Without the Mobile App there is no voucher to count (v1.1 `SELF_FIGS` less Vouchers Used).
        return props.can.mobileApp ? [all.sales, { ...all.messaged, ...used }, all.roi] : [all.sales, all.roi];
    }

    return [all.sales, all.messaged, all.rate, all.roi];
});

const trendPoints = computed(() => dayPoints((figures.value?.trend ?? []).map((d) => d.date)));

// ---- An announcement's Delivery.

const delivery = computed(() => {
    const sent = totals.value.sent;

    return {
        sent: formatNumber(sent),
        sentSub: channels.value.length === 1 ? sendChannelLabel(channels.value[0]) : undefined,
        delivered: formatNumber(totals.value.whatsappDelivered),
        deliveredSub: totals.value.whatsappSent ? __(':share of WhatsApp sent', { share: formatShare(totals.value.whatsappDelivered / totals.value.whatsappSent) }) : undefined,
        optOuts: unclosed.value ? dash : formatNumber(funnel.value.optedOut),
        optOutsSub: sent && !unclosed.value ? __(':share of sent', { share: formatShare(funnel.value.optedOut / sent) }) : undefined,
    };
});

// ---- Scheduled: Pre-Send Readiness and the First Message.

// The opted-out row is the builder's: the page shows the checks this send makes.
const checks = computed(() =>
    readinessChecks(props.plan, props.estimate, props.today, next.value ? { time: clockOf(next.value.sendAt), from: props.rules.quietFrom, until: props.rules.quietUntil } : undefined).filter(
        (check) => check.key !== 'optout',
    ),
);

// ---- Set-up.

const setup = computed(() => {
    const c = props.campaign;
    const type = campaignTypeLabel(c.timing, c.repeat) ?? __('Not set');
    const rows: [string, string][] = [[__('Type'), type]];

    if (!promo.value && channels.value.length) {
        rows.push([__('Channels'), channels.value.map(sendChannelLabel).join(', ')]);
    }

    if (promo.value) {
        rows.push([__('Promoted On'), c.places.map(placeLabel).join(', ') || __('Not set')]);
    }

    rows.push([__('Outlets'), outletsText(props.plan, props.outlets)]);

    if (c.goal === 'quiet_time') {
        rows.push([__('Quiet Time'), [c.hours ? `${clockText(c.hours[0])} to ${clockText(c.hours[1])}` : c.dayparts.map(daypartLabel).join(', '), c.days.length ? daysText(c.days) : null].filter(Boolean).join(', ')]);
        rows.push([__('Quiet Hours'), __(':from to :until', { from: clockText(props.rules.quietFrom), until: clockText(props.rules.quietUntil) })]);
    }

    if (c.occasion) {
        rows.push([__('Occasion'), __(c.occasion)]);
    }

    return rows;
});

// ---- The Preview: the message as it goes out.

const whatsapp = computed(() => (props.plan.channels.includes('whatsapp') ? previewWhatsapp(props.template) : null));
const previewChannels = computed(() => props.channelOrder.filter((channel) => props.plan.channels.includes(channel)));
const hasMessage = computed(() => previewChannels.value.length > 0 && !Object.keys(props.problems).some((field) => stepOfField(field, props.plan.goal) === 'message'));

function fill(key: string): string | null {
    if (key === 'voucher_name') {
        return props.campaign.voucher?.name ?? null;
    }

    if (key === 'occasion' && props.plan.details.occasion) {
        return __(props.plan.details.occasion);
    }

    if (props.plan.fills[key]?.source === 'text') {
        return props.plan.fills[key].text || null;
    }

    return props.blanks.find((blank) => blank.key === key)?.example ?? null;
}

const fallback = (key: string): string | null => props.plan.fills[key]?.fallback || null;

/** The Preview's props, wherever it shows: the rail on the full page, the one column in the slide-in. */
const preview = computed(() => ({
    whatsapp: whatsapp.value,
    sms: props.plan.channels.includes('sms') ? props.plan.sms_body : null,
    push: props.plan.channels.includes('push') ? { title: props.plan.push_title ?? '', body: props.plan.push_body ?? '' } : null,
    channels: previewChannels.value,
    fill,
    fallback,
    title: __('Preview'),
    brand: brand.value,
    smsFrom: props.smsFrom,
}));

/**
 * The slide-in keeps one column in tab order (`campaign-page.js` `embedBody`): Overview takes the live send's card
 * first, then its cards, then the stage card and Next Step; a Draft's or a Scheduled Campaign's Preview follows its
 * first card (`prevOv`). Breakdown takes no rail card; Set-up ends with the message's Preview, as a sent Campaign's
 * slide-in otherwise never shows it. A self-promote Campaign sends none.
 */
const embedPreview = computed(() => embedded && kind.value !== 'promo' && previewChannels.value.length > 0);
const railShown = computed(() => !embedded || tab.value === 'overview');

// ---- A draft's summary.

const draftSteps = computed(() => stepsFor(props.plan.goal).filter((step) => step !== 'review'));
// The Type is set on the When step.
const whenStep = computed(() => stepsFor(props.plan.goal).indexOf('when'));
const draftDone = computed(() => {
    const missing = new Set(Object.keys(props.problems).map((field) => stepOfField(field, props.plan.goal)));

    return draftSteps.value.filter((step) => !missing.has(step)).length;
});

// ---- The page's dialogs: Follow Up, Send Test and Promotion Spend (K6c).

const following = ref(false);
const testing = ref(false);
const spending = ref(false);

const sentWithin = (send: CampaignSend): boolean => Date.now() - Date.parse(send.finishedAt ?? send.sendAt) < 14 * 86_400_000;

/** Make It Automatic's Automation opens in its slide-in (v1.1 `autoLink`, `data-rec="auto"`); a new-tab click opens the page. */
function openAutomation(event: MouseEvent, automation: { id: number; name: string }): void {
    if (!isPlainClick(event)) {
        return;
    }

    event.preventDefault();
    openRecord(`/automations/${automation.id}`, { title: automation.name, opener: event.currentTarget as HTMLElement });
}
</script>

<template>
    <CdpLayout :title="__('Campaign')" back-href="/campaigns" :trail="{ list: __('All Campaigns'), href: '/campaigns', kind: __('Campaign'), tile: 'camp', icon: IconSpeakerphone, name: campaign.name }">
        <RecordHead :name="campaign.name" kind="camp" :icon="IconSpeakerphone" name-test="campaign-name">
            <template #chips>
                <span class="status-chip" :class="campaignStatusTone(status)" data-test="campaign-status">{{ campaignStatusLabel(status) }}</span>
            </template>
            <template v-if="can.manage" #actions>
                <template v-if="kind === 'draft'">
                    <button type="button" class="page-btn page-btn--danger" :disabled="busy" data-test="delete-draft" @click="asking = 'delete'">{{ __('Delete Draft') }}</button>
                    <Link :href="editHref" class="page-btn" data-test="continue-editing">{{ __('Continue Editing') }}</Link>
                </template>
                <template v-else>
                    <Link v-if="campaign.editable" :href="editHref" class="page-btn page-btn--sec" data-test="edit-campaign">{{ __('Edit') }}</Link>
                    <button v-if="kind === 'scheduled'" type="button" class="page-btn page-btn--danger" :disabled="busy" data-test="cancel-send" @click="asking = 'cancel'">{{ __('Cancel Send') }}</button>
                    <button v-else-if="open" type="button" class="page-btn page-btn--danger" :disabled="busy" data-test="end-campaign" @click="asking = 'end'">{{ __('End Campaign') }}</button>
                </template>
            </template>
            <template v-if="kind !== 'draft'" #links>
                <Link :href="`/campaigns?goal=${campaign.goal}`" class="k-camp" :title="__('Filter All Campaigns by this goal')" :data-label="__('Goal')" data-test="goal-link"
                    ><component :is="goal.icon" aria-hidden="true" /><span>{{ goal.name }}</span></Link
                >
                <span v-if="promo" :title="__('Promoted On')" :data-label="__('Promoted On')"><IconBrandInstagram aria-hidden="true" />{{ campaign.places.map(placeLabel).join(', ') || __('Not set') }}</span>
                <template v-else-if="campaign.segment">
                    <Link :href="rememberedLink(`/segments/${campaign.segment.id}`)" class="k-seg" :title="segmentTip" :data-label="__('Segment')" data-test="segment-link"><IconChartPie aria-hidden="true" /><span>{{ campaign.segment.name }}</span></Link>
                </template>
                <template v-if="can.mobileApp">
                    <template v-if="campaign.voucher">
                        <Link
                            v-if="can.vouchers"
                            :href="rememberedLink(`/vouchers/${campaign.voucher.id}`)"
                            class="k-vch"
                            :title="voucherKind ? __('Open voucher (:kind)', { kind: voucherKind }) : __('Open voucher')"
                            :data-label="__('Voucher')"
                            data-test="voucher-link"
                            ><IconTicket aria-hidden="true" /><span>{{ campaign.voucher.name }}</span></Link
                        >
                        <span v-else class="k-vch" :title="voucherKind ? __('Voucher: :kind', { kind: voucherKind }) : __('Voucher')" :data-label="__('Voucher')"><IconTicket aria-hidden="true" />{{ campaign.voucher.name }}</span>
                    </template>
                    <span v-else-if="!promo" :title="__('Voucher')" :data-label="__('Voucher')" data-test="message-only"><IconMessage aria-hidden="true" />{{ __('Message only') }}</span>
                </template>
                <span v-if="runs" :title="runs.note" :data-label="__('Runs')" data-test="runs"><IconCalendar aria-hidden="true" />{{ runs.text }}</span>
            </template>
            <template v-if="tabs.length" #tabs>
                <SegTabs :model-value="tab" :tabs="tabs" :label="__('Campaign')" class="self-start" @update:model-value="picked = $event" />
            </template>
        </RecordHead>

        <div class="rec-cols">
            <div class="rec-main">
                <!-- In the slide-in, the send going out leads the Overview. -->
                <LiveSendCard v-if="embedded && live && tab === 'overview' && kind !== 'draft'" :send="live" :paused="paused" :next="next" :manage="can.manage && open" :busy="busy" @toggle="post(paused ? 'resume' : 'pause')" />

                <!-- A draft: what is set so far; in the slide-in, its Preview after it. -->
                <template v-if="kind === 'draft'">
                    <DraftSoFar
                        :campaign="campaign"
                        :plan="plan"
                        :problems="problems"
                        :estimate="estimate"
                        :outlets="outlets"
                        :template="template?.name ?? null"
                        :manage="can.manage"
                        :mobile-app="can.mobileApp"
                    />
                    <MessagePreviewCard v-if="embedded && hasMessage" v-bind="preview" />
                </template>

                <template v-else-if="tab === 'setup'">
                    <Panel :title="__('Set-up')" data-test="setup">
                        <dl class="review-box">
                            <div v-for="[label, value] in setup" :key="label" class="review-row">
                                <dt class="review-k">{{ label }}</dt>
                                <dd class="review-v">{{ value }}</dd>
                            </div>
                        </dl>
                    </Panel>
                    <MessagePreviewCard v-if="embedPreview" v-bind="preview" />
                </template>

                <!-- Scheduled: the checks its first send makes; in the slide-in, its Preview after them. -->
                <template v-else-if="kind === 'scheduled'">
                    <Panel
                        :title="__('Pre-Send Readiness')"
                        :description="estimate === null ? __('Readiness could not be checked just now.') : readinessSummary(checks)"
                        data-test="readiness"
                    >
                        <ReadinessRows v-if="checks.length" :checks="checks" />
                    </Panel>
                    <MessagePreviewCard v-if="embedPreview" v-bind="preview" />
                </template>

                <template v-else-if="tab === 'breakdown' && figures">
                    <CampaignBreakdown :figures="figures" :sends="sends" :today="today" :paused="paused" :failed-members="failedMembers" />
                </template>

                <template v-else>
                    <p v-if="figures?.unavailable" class="data-tbl-empty" data-test="figures-unavailable">{{ __('Results cannot be read just now. Try again shortly.') }}</p>
                    <p v-else-if="pending" class="rail-p" data-test="figures-pending">{{ pending }}</p>
                    <p v-else-if="figures?.asOf" class="rail-p" data-test="figures-as-of">{{ __('Results as of :date, the last Closed Day.', { date: formatDate(figures.asOf) }) }}</p>

                    <!-- An announcement: how its messages went out, live from the app; its opt-outs once a day closes. -->
                    <template v-if="kind === 'announce'">
                        <Panel v-if="totals.sent > 0" :title="__('Delivery')" data-test="delivery">
                            <div class="live-tiles live-tiles--card">
                                <div data-test="delivery-sent">
                                    <span>{{ __('Sent') }}</span><b>{{ delivery.sent }}</b><span v-if="delivery.sentSub">{{ delivery.sentSub }}</span>
                                </div>
                                <div v-if="channels.includes('whatsapp')" data-test="delivery-delivered">
                                    <span>{{ __('WhatsApp Delivered') }}</span><b>{{ delivery.delivered }}</b><span v-if="delivery.deliveredSub">{{ delivery.deliveredSub }}</span>
                                </div>
                                <div data-test="delivery-optouts">
                                    <span>{{ __('Opt-outs') }}</span><b>{{ delivery.optOuts }}</b><span v-if="delivery.optOutsSub">{{ delivery.optOutsSub }}</span>
                                </div>
                            </div>
                        </Panel>
                        <Panel v-if="totals.cost > 0" :title="__('Cost')" data-test="cost">
                            <CostRows
                                :rows="[
                                    { key: 'messaging', label: __('Messaging'), value: formatMoney(totals.cost, 'MYR') },
                                    { key: 'per-member', label: __('Cost per Member Reached'), value: totals.sent ? formatMoney(Math.round(totals.cost / totals.sent), 'MYR') : dash, total: true },
                                ]"
                            />
                        </Panel>
                    </template>

                    <template v-else>
                        <GoalResultCard
                            v-if="definition"
                            :definition="definition"
                            :goal="pending ? null : (figures?.goal ?? null)"
                            :festival="plan.details.festival"
                            :year="Number((campaign.runs?.from ?? today).slice(0, 4))"
                        />

                        <FigureTrendCard
                            v-if="trendPoints.length >= 2"
                            :title="__('Campaign Trend')"
                            :figures="trendFigureList"
                            :points="trendPoints"
                            :empty="__('No orders yet.')"
                            data-test="campaign-trend"
                        />

                        <Panel
                            v-if="kind === 'campaign'"
                            :title="__('From Message to Order')"
                            :description="__('Opted-in members tracked within 14 days of a campaign message')"
                            data-test="message-funnel"
                        >
                            <p v-if="pending" class="rail-p">{{ __('Members who order after a message show here.') }}</p>
                            <MessageFunnel v-else :steps="steps" :lead="lead" />
                        </Panel>

                        <Panel :title="__('Cost and Return')" :description="costSub" data-test="cost-return">
                            <CostRows v-if="shownCostRows.length" :rows="shownCostRows">
                                <template #action="{ row }">
                                    <button
                                        v-if="row.key === 'promotion' && can.manage"
                                        type="button"
                                        class="text-(length:--fs-sm) font-semibold text-(--beely-blue)"
                                        data-test="promotion-spend-edit"
                                        @click="spending = true"
                                    >
                                        {{ promotionSpend ? __('Edit') : __('Add') }}
                                    </button>
                                </template>
                            </CostRows>
                            <p v-if="!costFilled" class="rail-p">{{ firstDay ? __('Cost and return fill in with the results.') : __('Cost and return update after the first send.') }}</p>
                        </Panel>
                    </template>
                </template>
            </div>

            <aside v-if="railShown" class="rec-rail" :aria-label="__('Action rail')">
                <!-- A draft: its Preview once it has a message, then Draft Summary. -->
                <template v-if="kind === 'draft'">
                    <MessagePreviewCard v-if="!embedded && hasMessage" v-bind="preview" />
                    <RailBox :title="__('Draft Summary')" data-test="draft-summary">
                        <dl class="rail-rows">
                            <div>
                                <dt>{{ __('Completed') }}</dt>
                                <dd>{{ __(':done of :count steps', { done: draftDone, count: draftSteps.length }) }}</dd>
                            </div>
                            <div v-if="campaign.timing === null && whenStep >= 0" class="rail-row-go">
                                <dt>{{ __('Type') }}</dt>
                                <dd>
                                    <span class="review-miss"><IconAlertCircle :size="14" aria-hidden="true" />{{ __('Not set') }}</span>
                                    <Link v-if="can.manage" :href="`/campaigns/${campaign.id}/build?step=${whenStep}`" class="review-go" data-test="draft-type-go">
                                        {{ __('Step :n', { n: whenStep + 1 }) }}
                                    </Link>
                                </dd>
                            </div>
                            <div v-else>
                                <dt>{{ __('Type') }}</dt>
                                <dd>{{ setup[0][1] }}</dd>
                            </div>
                        </dl>
                    </RailBox>
                </template>

                <!-- Scheduled: the First Message, then its Preview. -->
                <template v-else-if="kind === 'scheduled'">
                    <RailBox :title="__('First Message')" :sub="__('You can edit or cancel it until it goes out.')" data-test="first-message">
                        <dl class="rail-rows">
                            <div v-if="next">
                                <dt>{{ __('When') }}</dt>
                                <dd>{{ momentText(next.sendAt) }}</dd>
                            </div>
                            <div v-if="estimate">
                                <dt>{{ __('To') }}</dt>
                                <dd>{{ __('about :count members', { count: formatNumber(estimate.will) }) }}</dd>
                            </div>
                            <div v-if="estimate">
                                <dt>{{ __('Cost') }}</dt>
                                <dd>{{ __('about :cost', { cost: formatMoney(estimate.cost, 'MYR') }) }}</dd>
                            </div>
                        </dl>
                        <div v-if="can.manage && plan.channels.length" class="rail-acts">
                            <button type="button" class="page-btn page-btn--sec page-btn--sm" data-test="send-test" @click="testing = true">{{ __('Send Test') }}</button>
                        </div>
                    </RailBox>
                    <MessagePreviewCard v-if="!embedded && previewChannels.length" v-bind="preview" />
                </template>

                <template v-else>
                    <!-- The send going out, its counts live (in the slide-in, it leads the column instead). -->
                    <LiveSendCard v-if="live && !embedded" :send="live" :paused="paused" :next="next" :manage="can.manage && open" :busy="busy" @toggle="post(paused ? 'resume' : 'pause')" />

                    <!-- Between sends: the next one, sized on the sends so far. -->
                    <RailBox v-if="!live && next && open" :title="__('Next Message')" :sub="paused ? __('Paused. No messages will send until you resume.') : undefined" data-test="next-message">
                        <dl class="rail-rows">
                            <div>
                                <dt>{{ __('When') }}</dt>
                                <dd>{{ momentText(next.sendAt) }}</dd>
                            </div>
                            <div v-if="nextGuess">
                                <dt>{{ __('To') }}</dt>
                                <dd>{{ __('about :count members', { count: formatNumber(nextGuess.members) }) }}</dd>
                            </div>
                            <div v-if="nextGuess">
                                <dt>{{ __('Cost') }}</dt>
                                <dd>{{ __('about :cost', { cost: formatMoney(nextGuess.cost, 'MYR') }) }}</dd>
                            </div>
                        </dl>
                        <div v-if="can.manage" class="rail-acts">
                            <Link v-if="campaign.editable" :href="editNextHref" class="page-btn page-btn--sec page-btn--sm" data-test="edit-next">{{ __('Edit Next Message') }}</Link>
                            <button type="button" class="page-btn page-btn--sec page-btn--sm" :disabled="busy" :data-test="paused ? 'resume' : 'pause'" @click="post(paused ? 'resume' : 'pause')">
                                {{ paused ? __('Resume') : __('Pause') }}
                            </button>
                        </div>
                    </RailBox>

                    <!-- The last send just out: its results fill in over 14 days. -->
                    <RailBox
                        v-else-if="!live && open && last && !promo && sentWithin(last)"
                        :title="sendName(last)"
:sub="kind === 'announce' ? undefined : __('Results update as members order over the next 14 days.')"
                        data-test="just-sent"
                    >
                        <template #chip><span class="status-chip status-chip--good">{{ __('Sent') }}</span></template>
                        <dl class="rail-rows">
                            <div>
                                <dt>{{ __('When') }}</dt>
                                <dd>{{ momentText(last.startedAt ?? last.sendAt) }}</dd>
                            </div>
                        </dl>
                    </RailBox>

                    <RailBox v-if="can.manage" :title="__('Next Step')" :sub="open ? __('What would you like to do next?') : undefined" data-test="next-step">
                        <div v-if="followUp && (followUp.notOrdered || followUp.notUsed)" class="nx-row" data-test="follow-up-row">
                            <b>{{ followUp.notOrdered === 1 ? __('Follow Up with 1 Member') : __('Follow Up with :count Members', { count: formatNumber(followUp.notOrdered) }) }}</b>
                            <span>
                                {{
                                    hasVoucher
                                        ? __('Message recipients who have not ordered yet. One follow-up per campaign, without reissuing the voucher.')
                                        : __('Message recipients who have not ordered yet. One follow-up per campaign.')
                                }}
                            </span>
                            <button type="button" class="page-btn page-btn--sm" data-test="follow-up" @click="following = true">{{ __('Follow Up') }}</button>
                        </div>
                        <div class="nx-row">
                            <b>{{ promo ? __('Run It Again') : __('Duplicate Campaign') }}</b>
                            <span>
                                {{
                                    promo
                                        ? hasVoucher
                                            ? __('Same voucher with a new code, for a new influencer or post.')
                                            : __('Same promotion with a new code, for a new influencer or post.')
                                        : kind === 'announce'
                                          ? __('Reuses this segment and message for a new run.')
                                          : __('Reuses this segment, offer, and message for a new run.')
                                }}
                            </span>
                            <Link :href="copyHref" class="page-btn page-btn--sm" :class="{ 'page-btn--sec': open }" data-test="duplicate">{{ __('Duplicate') }}</Link>
                        </div>
                        <div v-if="makeAutomatic" class="nx-row" data-test="make-automatic-row">
                            <b>{{ __('Make It Automatic') }}</b>
                            <span v-if="makeAutomatic.automation?.on">
                                {{ __('Updates') }}
                                <a
                                    :href="`/automations/${makeAutomatic.automation.id}`"
                                    class="elink elink--auto"
                                    :title="__('Open automation')"
                                    data-test="make-automatic-automation"
                                    @click="openAutomation($event, makeAutomatic.automation)"
                                    ><IconRefresh :size="14" aria-hidden="true" /><span>{{ makeAutomatic.automation.name }}</span></a
                                >
                                {{ hasVoucher ? __('with this voucher and message after you review the changes.') : __('with this message after you review the changes.') }}
                            </span>
                            <span v-else-if="makeAutomatic.automation">
                                {{ __('Updates') }}
                                <a
                                    :href="`/automations/${makeAutomatic.automation.id}`"
                                    class="elink elink--auto"
                                    :title="__('Open automation')"
                                    data-test="make-automatic-automation"
                                    @click="openAutomation($event, makeAutomatic.automation)"
                                    ><IconRefresh :size="14" aria-hidden="true" /><span>{{ makeAutomatic.automation.name }}</span></a
                                >
                                {{ hasVoucher ? __('with this voucher and message after you review the changes. It stays off until you turn it on.') : __('with this message after you review the changes. It stays off until you turn it on.') }}
                            </span>
                            <span v-else>{{ hasVoucher ? __('Sets up the Lapsed member automation with this voucher and message.') : __('Sets up the Lapsed member automation with this message.') }}</span>
                            <Link :href="`/automations/build?from=${campaign.id}`" class="page-btn page-btn--sec page-btn--sm" data-test="make-automatic">{{ __('Make It Automatic') }}</Link>
                        </div>
                    </RailBox>
                </template>
            </aside>
        </div>

        <ConfirmAction
            v-if="asked"
            :open="asking !== null"
            :title="asked.title"
            :description="asked.description"
            :keep="asked.keep"
            :action="asked.action"
            :busy="busy"
            :test-id="asking ?? ''"
            @update:open="(value) => !value && (asking = null)"
            @confirm="asked.go()"
        />
        <FollowUpDialog v-if="followUp" v-model:open="following" :campaign-id="campaign.id" :name="campaign.name" :choice="followUp" :has-voucher="hasVoucher" :rules="rules">
            <MessagePreviewCard
                :whatsapp="followUp.message.channels.includes('whatsapp') ? previewWhatsapp(followUp.message.starter ?? template) : null"
                :sms="followUp.message.channels.includes('sms') ? followUp.message.sms : null"
                :push="followUp.message.channels.includes('push') ? followUp.message.push : null"
                :channels="channelOrder.filter((channel) => followUp!.message.channels.includes(channel))"
                :fill="fill"
                :fallback="fallback"
                :title="__('Message')"
                :brand="brand"
                :sms-from="smsFrom"
            />
        </FollowUpDialog>
        <CampaignTestDialog v-if="kind === 'scheduled' && can.manage" v-model:open="testing" :plan="plan" :test-phones="testPhones" :channel-order="channelOrder" />
        <PromotionSpendDialog v-if="kind === 'promo' && can.manage" v-model:open="spending" :campaign-id="campaign.id" :name="campaign.name" :spend="campaign.promotionSpend" />
    </CdpLayout>
</template>
