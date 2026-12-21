<script setup lang="ts">
import { Card } from '@genie/ui/components/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@genie/ui/components/dropdown-menu';
import { useExportSection } from '@genie/ui/lib/page-export';
import { Link, router, usePage } from '@inertiajs/vue3';
import { IconAlertCircle, IconBolt, IconCalendar, IconDots, IconPlayerPause, IconRefresh, IconSpeakerphone, IconTag, IconTicket } from '@tabler/icons-vue';
import { computed, onMounted, ref, useTemplateRef } from 'vue';
import { campaignStatusLabel, campaignStatusTone, campaignTypeLabel } from '@/campaignPage';
import type { CampaignStatus } from '@/campaignPage';
import { changeOf } from '@/change';
import type { Better } from '@/change';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import FigureTrendCard from '@/components/charts/FigureTrendCard.vue';
import type { ComparedLine, TrendFigure } from '@/components/charts/FigureTrendCard.vue';
import RecordLink from '@/components/list/RecordLink.vue';
import { picksUrl } from '@/components/measure/compareWith';
import ComparePicker from '@/components/page/ComparePicker.vue';
import DistTable from '@/components/page/DistTable.vue';
import type { DistPart } from '@/components/page/DistTable.vue';
import Panel from '@/components/page/Panel.vue';
import RecordHead from '@/components/page/RecordHead.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import SegTabs from '@/components/page/SegTabs.vue';
import SortTh from '@/components/page/SortTh.vue';
import { useTableSort } from '@/components/page/tableSort';
import ReadyCheck from '@/components/vouchers/ReadyCheck.vue';
import SendTestDialog from '@/components/vouchers/SendTestDialog.vue';
import WalletPreview from '@/components/vouchers/WalletPreview.vue';
import { figureCell, textCell } from '@/exportCells';
import { __, formatDate, formatDateTime, formatMoney, formatMoneyCompact, formatNumber, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { comparisonLegend, periodSearch, urlPeriodQuery, withPeriod } from '@/periodScope';
import { embedded, openRecord } from '@/records';
import { salesChannelLabel } from '@/segments';
import { COMPARE_COLORS, countAxis, intervalSteps, keepSlots, periodPoints } from '@/trend';
import type {
    AnalyticsPeriod,
    ComparedVoucher,
    SharedProps,
    VoucherCarrierRow,
    VoucherCodeBatchRow,
    VoucherDistributionRow,
    VoucherFigure,
    VoucherIssueRow,
    VoucherPageDetails,
    VoucherPerformanceData,
    VoucherProfile,
    VoucherRow,
    VoucherTestPhone,
} from '@/types/cdp';
import {
    codeBatchLabel,
    codeKindLabel,
    usesText,
    datesText,
    distributionName,
    whenText,
    dealItems,
    discountText,
    isLineKind,
    issueSourceLabel,
    malaysianToday,
    orderTypesOf,
    sentInCampaigns,
    validityText,
    voucherStageLabel,
    voucherStageNote,
    voucherRuns,
    voucherStageTone,
    voucherTypeLabel,
    voucherTypeOf,
    walletTerms,
    whoCanUseText,
} from '@/vouchers';

/**
 * A Voucher (CDP prototype v1.1 `voucher.html`): its name and stage with its actions, the links row naming what it is
 * (its offer, type, distribution, the Campaign or Automation that carries it, the days it runs), then its tabs.
 * Its main action follows how Members get it (v1.1's `primaryCta`). Before it starts, Ready to Issue or Launch
 * Readiness stands in for Performance, beside the Wallet Preview. Performance follows the period, live from the POS
 * Orders that used it: Voucher Trend, who used it, whether they came back, by channel or outlet, and its figures since
 * it started. Terms reads its terms and how it is given, with Edit, beside the Wallet Preview;
 * a promo Voucher's Codes its code batches, each to download, with Add Codes (ADR-050); Campaigns each Campaign and
 * Automation that carries it, with what each issued and what was used; Issues its latest Offer Issues. The period drives
 * Performance only, so its picker shows there.
 */
const props = defineProps<{
    voucher: VoucherPageDetails;
    tab: 'performance' | 'terms' | 'codes' | 'campaigns' | 'issues';
    /** Performance only, once the Voucher has been issued and the Tenant has a POS Order. */
    period: AnalyticsPeriod | null;
    firstOrderOn: string | null;
    asOf: string;
    performance: VoucherPerformanceData | null;
    /** The Breakdown's outlet IDs' names. */
    outletNames: Record<string, string>;
    profile: VoucherProfile;
    distribution: VoucherDistributionRow[];
    /** The Campaigns launched with it, the latest first, then the Automations that give it, on or off (HITL 104). */
    carriers: VoucherCarrierRow[];
    /** Issues only: the latest first. */
    issues: VoucherIssueRow[];
    /** Codes only, for a promo Voucher: its code batches, the newest first. */
    codes: VoucherCodeBatchRow[];
    /** Performance only: Compare vouchers' list, the Tenant's other Vouchers, the most used first. */
    compareWith: VoucherRow[];
    /** The picked Vouchers' Voucher Trend, in the order picked. */
    compared: ComparedVoucher[];
    /** Send to Test Members (HITL 63): the Tenant's Test Phones (K2e); empty for staff who don't manage Vouchers. */
    testPhones: VoucherTestPhone[];
    canAddTestPhone: boolean;
}>();

const dash = '—';
const page = usePage<SharedProps>();
const cash = computed(() => props.voucher.kind === 'cash');
const stage = computed(() => props.voucher.stage.key);
/** Members collect it with a promo code (ADR-050). */
const promo = computed(() => props.voucher.distribution === 'promo_code');

// ---- The header and its actions.

const statusError = computed(() => (page.props.errors as Record<string, string | undefined>).status);
/** Staff who manage Vouchers act on it; everyone else who sees Voucher Performance opens it to read (HITL 53). */
const manages = computed(() => page.props.nav.vouchers);
/** The dates this page's links to other period pages carry: Performance's, or on another tab the ones in the URL. */
const periodQuery = computed(() => props.period?.query ?? urlPeriodQuery(page.url));
const canSend = computed(() => manages.value && props.voucher.issuable && page.props.nav.campaigns);
/**
 * Send to Test Members, before launch too (v1.1's Ready to Issue, HITL 73 and 105): a Ready, Scheduled or Running
 * Voucher, whose test copy can be used from today; a paused one says to resume it first. Its caps don't matter. A Draft
 * is not finished, so it has nothing to test (its own page, `Draft.vue`).
 */
const offersTest = computed(() => manages.value && props.voucher.status !== 'ended' && props.voucher.status !== 'draft' && !props.voucher.ended && !props.voucher.expired);
const testBlocked = computed((): string | null => (props.voucher.status === 'paused' ? __('This voucher is paused: resume it to test it.') : null));
const testing = ref(false);
/**
 * Pause a Running Voucher, Resume a paused one: one that has not started has nothing running to pause (v1.1's
 * `CAN_PAUSE`, not Ready, Scheduled, a Draft or Ended). In a slide-in they are More's first item, as v1.1's
 * `voucher.html` (`CAN_PAUSE && window.__EMBED`).
 */
const pauses = computed(() => manages.value && stage.value === 'running');
const resumes = computed(() => manages.value && stage.value === 'paused');

/**
 * The header's main action, as v1.1's `primaryCta` follows how Members get it (D p.06): an Ended Voucher is only
 * duplicated; a promo one adds codes (ADR-050); one that goes out in Campaigns (or that nothing gives yet) is sent in
 * one, when it can be; any other, given by a Reward or a tier's or referral's reward, opens Edit Terms. Ready to Issue
 * repeats it.
 */
type Primary = 'duplicate' | 'codes' | 'send' | 'edit';
const primary = computed((): Primary | null => {
    if (!manages.value) {
        return null;
    }

    if (stage.value === 'ended') {
        return 'duplicate';
    }

    if (promo.value) {
        return 'codes';
    }

    return sentInCampaigns(props.voucher.givenThrough) && canSend.value ? 'send' : 'edit';
});
const sendHref = computed(() => `/campaigns/create?voucher=${props.voucher.id}`);
const editHref = computed(() => `/vouchers/${props.voucher.id}/edit`);
const addCodesHref = computed(() => `/vouchers/${props.voucher.id}/codes/create`);

/** Before it starts, Ready to Issue stands in for Performance (v1.1's `NOTYET`). */
const notYet = computed(() => stage.value === 'ready' || stage.value === 'scheduled');

/** The Wallet Preview, beside Ready to Issue and the Terms. */
const wallet = computed(() => ({
    name: props.voucher.name,
    benefit: discountText(props.voucher.terms),
    terms: walletTerms(props.voucher.terms, props.voucher.validity),
    stage: stage.value,
}));

// Old links to the prototype's own test page arrive with `?test=1`: the dialog opens once, and the parameter goes.
onMounted(() => {
    const url = new URL(window.location.href);

    if (url.searchParams.get('test') === '1') {
        url.searchParams.delete('test');
        // Through Inertia, whose own page URL would put it back otherwise; no request, the page stays as it is.
        router.replace({ url: url.pathname + url.search + url.hash, preserveState: true, preserveScroll: true });
        testing.value = offersTest.value;
    }
});

function act(action: 'pause' | 'resume' | 'copy'): void {
    router.post(`/vouchers/${props.voucher.id}/${action}`, {}, { preserveScroll: action !== 'copy' });
}

function end(): void {
    if (window.confirm(__('End this Voucher? It is no longer issued, and Members can no longer use the copies they hold, except on an order they have already started. This cannot be undone.'))) {
        router.post(`/vouchers/${props.voucher.id}/end`, {}, { preserveScroll: true });
    }
}

// ---- The tabs ride in the URL; Performance asks the server for its figures.

// A promo Voucher's Codes after Terms (v1.1 `TABS`). It has no Campaigns: nothing can carry it (ADR-050 §5), and v1.1
// shows Campaigns only where something does; every other Voucher keeps it (HITL 104).
const tabs = computed(() => [
    { key: 'performance', label: __('Performance') },
    { key: 'terms', label: __('Terms') },
    ...(promo.value ? [{ key: 'codes', label: __('Codes') }] : [{ key: 'campaigns', label: __('Campaigns') }]),
    { key: 'issues', label: __('Issues') },
]);

function openTab(key: string): void {
    const url = new URL(window.location.href);

    if (key === 'performance') {
        url.searchParams.delete('tab');
    } else {
        url.searchParams.set('tab', key);
    }

    router.get(url.pathname + url.search, {}, { preserveState: true, preserveScroll: true, replace: true });
}

// ---- The links row (`voucher.html` `entityLinks`): Offer, Type, Distribution, what carries it, Runs.

const today = malaysianToday();
/** All Vouchers is for staff who manage Vouchers: everyone else reads Type and Distribution as plain words. */
const typeHref = computed(() => (manages.value ? withPeriod(`/vouchers?type=${voucherTypeOf(props.voucher)}`, periodQuery.value) : null));
const distributionText = computed(() => props.voucher.givenThrough.map(issueSourceLabel).join(', '));
const distributionHref = computed(() =>
    manages.value && props.voucher.givenThrough.length > 0 ? withPeriod(`/vouchers?given=${props.voucher.givenThrough.join(',')}`, periodQuery.value) : null,
);
/** Campaign and Automation pages are for staff who manage Campaigns. */
const opensCarriers = computed(() => page.props.nav.campaigns);
const carrierHref = (carrier: VoucherCarrierRow): string => (carrier.kind === 'campaign' ? `/campaigns/${carrier.id}` : `/automations/${carrier.id}`);
const runs = computed(() => voucherRuns(props.voucher, today));
const stageNote = computed(() => voucherStageNote(props.voucher.stage));

// ---- Campaigns Sending It (`voucher.html`'s Campaigns tab).

const carrierRows = computed(() =>
    props.carriers.map((carrier) => ({
        key: `${carrier.kind}-${carrier.id}`,
        kind: carrier.kind,
        name: carrier.name,
        href: carrierHref(carrier),
        status: carrier.kind === 'campaign' ? campaignStatusLabel(carrier.status as CampaignStatus) : carrier.status === 'on' ? __('On') : __('Off'),
        tone: carrier.kind === 'campaign' ? campaignStatusTone(carrier.status as CampaignStatus) : carrier.status === 'on' ? 'status-chip--good' : '',
        type: carrier.kind === 'campaign' ? (campaignTypeLabel(carrier.timing, carrier.repeat) ?? dash) : __('Automation'),
        issued: formatNumber(carrier.issued),
        used: formatNumber(carrier.used),
    })),
);

/** A row opens its Campaign or Automation from anywhere on it, unless the click was on a link or text being selected. */
function openCarrier(href: string, event: MouseEvent): void {
    if (!opensCarriers.value || (event.target as HTMLElement).closest('a, button') || window.getSelection()?.toString()) {
        return;
    }

    openRecord(href, { opener: (event.currentTarget as HTMLElement).querySelector<HTMLElement>('a[href]') });
}

/** Back to Voucher Performance, for staff who do not manage Vouchers, on the dates this page shows. */
const voucherPerformanceHref = computed(() => `/vouchers/performance${periodSearch(periodQuery.value)}`);
/** Back, and the trail's list: All Vouchers for staff who manage them, else Voucher Performance; each on these dates. */
const listHref = computed(() => (manages.value ? withPeriod('/vouchers', periodQuery.value) : voucherPerformanceHref.value));

// ---- Voucher Trend: several figures at once, each on its unit's scale; one against the period before.

const money = (sen: number): string => formatMoney(sen, 'MYR');
const moneyAxis = (sen: number): string => formatMoneyCompact(sen, 'MYR');
/** Voucher ROI: sales less discount for each ringgit of discount, as the prototype prints it. */
const roi = (ratio: number): string => formatMoney(Math.round(ratio * 100), 'MYR');

const FIGURES = computed<{ key: VoucherFigure; label: string; format: (value: number) => string; axisLabel: (value: number) => string; unit: string; better: Better; tip: string }[]>(() => [
    { key: 'used', label: __('Vouchers Used'), format: formatNumber, axisLabel: countAxis, unit: 'count', better: 'higher', tip: __('Orders it was used on, less those voided or refunded in full') },
    {
        key: 'discount',
        label: cash.value ? __('Value Paid') : __('Discount Given'),
        format: money,
        axisLabel: moneyAxis,
        unit: 'money',
        better: 'lower',
        tip: cash.value ? __('What its copies paid on those orders') : __('What its copies took off those orders'),
    },
    { key: 'sales', label: __('Voucher Order Sales'), format: money, axisLabel: moneyAxis, unit: 'money', better: 'higher', tip: __('Order value, before the discount, of orders where the voucher was used.') },
    {
        key: 'roi',
        label: __('Voucher ROI'),
        format: roi,
        axisLabel: (ratio) => formatMoneyCompact(Math.round(ratio * 100), 'MYR'),
        unit: 'ratio',
        better: 'higher',
        tip: __('Voucher order sales less discount, for each RM 1 of discount'),
    },
]);

const trendFigures = computed<TrendFigure[]>(() =>
    FIGURES.value.map((figure) => {
        const now = props.performance?.now[figure.key] ?? null;
        const before = props.performance?.before?.[figure.key] ?? null;

        return {
            key: figure.key,
            label: figure.label,
            tip: figure.tip,
            value: now === null ? dash : figure.format(now),
            change: changeOf(now, before, { better: figure.better }),
            format: figure.format,
            axisLabel: figure.axisLabel,
            unit: figure.unit,
            series: props.performance?.series[figure.key] ?? [],
            previous: props.performance?.previous?.[figure.key] ?? null,
        };
    }),
);

const trendPoints = computed(() => (props.period ? periodPoints(props.period) : []));

// ---- Compare vouchers (HITL 30, `voucher.html`): up to four other Vouchers on Voucher Trend, each its own line.

const compareItems = computed(() => props.compareWith.map((other) => ({ id: other.id, name: other.name, sub: voucherStageLabel(other.stage.key) })));

/** The picks, in the URL's `with`; a pick shows at once and its line comes with the reload. */
const picks = ref<number[]>(props.compared.map((other) => other.id));

/** Each pick keeps its colour while it stays picked (`shell.js` `colourSlots`). */
const slots = ref<Record<string, number>>(keepSlots({}, picks.value.map(String)));

const comparedLines = computed<ComparedLine[]>(() =>
    picks.value.flatMap((id) => {
        const other = props.compared.find((compared) => compared.id === id);

        return other === undefined ? [] : [{ key: String(id), label: other.name, color: COMPARE_COLORS[slots.value[id] ?? 0], series: other.series }];
    }),
);

function compare(ids: number[]) {
    picks.value = ids;
    slots.value = keepSlots(slots.value, ids.map(String));

    router.get(picksUrl(ids), {}, { only: ['compared'], preserveState: true, preserveScroll: true, replace: true });
}
const noUses = computed(() => (props.performance?.now.used ?? 0) === 0);

// ---- Who used it and whether they came back.

const whoParts = computed<DistPart[]>(() => {
    const who = props.performance?.who;

    return who
        ? [
              { key: 'new', label: __('New Members'), count: who.new, color: 'var(--data-1)' },
              { key: 'wonBack', label: __('Won Back'), count: who.wonBack, color: 'var(--heat-4)' },
              { key: 'regular', label: __('Regulars'), count: who.regular, color: 'var(--axis)' },
          ]
        : [];
});

const repeatParts = computed<DistPart[]>(() => {
    const repeat = props.performance?.repeat;

    if (!repeat) {
        return [];
    }

    const parts: DistPart[] = [
        { key: 'within30', label: __('Within 30 Days'), count: repeat.within30, color: 'var(--data-1)' },
        { key: 'within60', label: __('31 to 60 Days'), count: repeat.within60, color: 'var(--heat-4)' },
        { key: 'notBack', label: __('Not Back in 60 Days'), count: repeat.notBack, color: 'var(--axis)' },
    ];

    // Members whose use was under 60 days ago and who have not been back yet: too soon to say.
    return repeat.tooSoon > 0 ? [...parts, { key: 'tooSoon', label: __('Too Soon to Tell'), count: repeat.tooSoon, color: 'var(--line)' }] : parts;
});

// ---- Breakdown.

type BreakdownBy = 'channel' | 'outlet';
const breakdownBy = ref<BreakdownBy>('channel');
const breakdownOptions = computed(() => [
    { value: 'channel' as const, label: __('By Order Channel') },
    { value: 'outlet' as const, label: __('By Outlet') },
]);

const breakdownRows = computed(() => {
    const used = props.performance?.now.used ?? 0;

    return (props.performance?.breakdown[breakdownBy.value] ?? []).map((row) => ({
        key: row.key,
        name: breakdownBy.value === 'channel' ? salesChannelLabel(row.key) : (props.outletNames[row.key] ?? row.key),
        used: formatNumber(row.used),
        discount: money(row.discount),
        share: used === 0 ? dash : formatShare(row.used / used),
    }));
});

/** Points-to-voucher and each Reward's price (v1.1's Redeemed In), e.g. "Points-to-voucher, 500 points". */
const pointsToVoucher = (points: number): string => __('Points-to-voucher, :count points', { count: formatNumber(points) });
const redeemedIn = computed(() => (props.profile.redeemed?.rewards ?? []).map((reward) => pointsToVoucher(reward.points)).join('; '));
/** Given only by Rewards (v1.1's Claim with points): Redemptions stands in for Vouchers Issued. */
const onlyRedeemed = computed(() => props.profile.redeemed !== null && props.voucher.givenThrough.every((source) => source === 'reward'));

const breakdownTable = useTemplateRef<HTMLElement>('breakdownTable');
const profileList = useTemplateRef<HTMLElement>('profileList');

// The page's Excel export: the Breakdown and the Profile, each a sheet (the trend card and the parts give their own).
useExportSection(
    () => ({
        columns: [breakdownBy.value === 'channel' ? __('Order Channel') : __('Outlet'), __('Used'), cash.value ? __('Value Paid') : __('Discount Given'), __('Share')],
        rows: breakdownRows.value.map((row) => [textCell(row.name), figureCell(row.used), figureCell(row.discount), figureCell(row.share)]),
    }),
    () => breakdownTable.value,
);
useExportSection(
    () => ({
        columns: ['', __('Since it started')],
        rows: [
            [textCell(__('Started')), textCell(props.profile.startedOn ? formatDate(props.profile.startedOn) : __('Not started'))],
            ...(props.profile.redeemed
                ? [
                      [textCell(__('Redeemed In')), textCell(redeemedIn.value)],
                      [textCell(__('Redemptions')), figureCell(formatNumber(props.profile.redeemed.redemptions))],
                      [textCell(__('Points Spent')), figureCell(formatNumber(props.profile.redeemed.pointsSpent))],
                  ]
                : []),
            ...(onlyRedeemed.value ? [] : [[textCell(__('Vouchers Issued')), figureCell(formatNumber(props.profile.issued))]]),
            [textCell(__('Vouchers Used')), figureCell(formatNumber(props.profile.used))],
            [textCell(__('Use Rate')), figureCell(props.profile.useRate === null ? dash : formatShare(props.profile.useRate))],
            [textCell(__('Outstanding')), figureCell(props.profile.outstanding === null ? dash : formatNumber(props.profile.outstanding))],
        ],
    }),
    () => profileList.value,
);

// ---- Terms, in the builder's Review box.

const termRows = computed<[string, string | null][]>(() => {
    const terms = props.voucher.terms;
    const caps = props.voucher.caps;

    // v1.1's `recordTerms`, in its order and Title Case (`titleLabel`), with the dates the CDP keeps and its own caps.
    return [
        [__('Type'), voucherTypeLabel(props.voucher)],
        [__('Offer'), discountText(terms)],
        // A line-level deal's Items are those it names (v1.1's record `items`), the item got last.
        ...(cash.value
            ? []
            : ([[__('Items'), isLineKind(terms.kind) ? dealItems(terms).join(', ') : terms.menu_item_ids?.length ? terms.menu_item_ids.join(', ') : __('All menu items')]] as [string, string][])),
        [__('Who Can Use It'), whoCanUseText(props.voucher.who)],
        [__('Outlets'), terms.outlet_ids?.length ? terms.outlet_ids.join(', ') : __('All outlets')],
        // None kept is every type (v1.1 `voucher-model.js:113`).
        [__('Order Types'), orderTypesOf(terms.order_types) ?? dash],
        [__('Valid'), datesText(terms, props.voucher.validity.mode) ?? dash],
        [__('Valid For'), validityText(props.voucher.validity) ?? __('Until the last day')],
        [__('When'), whenText(terms)],
        // Money off's (v1.1 `minSpendAsked`); a Free item's Minimum Subtotal is in its Offer.
        ...(cash.value || isLineKind(terms.kind) ? [] : ([[__('Minimum Spend'), terms.min_spend > 0 ? money(terms.min_spend) : __('None')]] as [string, string][])),
        [__('Uses per Member'), usesText(terms)],
        [__('Total Cap'), caps.total === null ? __('No limit') : __(':count copies', { count: formatNumber(caps.total) })],
        // Not a term of v1.1's (V8): only a Voucher saved with one shows it.
        ...(caps.perMember === null ? [] : ([[__('Copies per Member'), formatNumber(caps.perMember)]] as [string, string][])),
        [__('Daily Cap per Outlet'), caps.perOutletDaily === null ? __('No limit') : __(':count uses', { count: formatNumber(caps.perOutletDaily) })],
        ...(cash.value
            ? []
            : ([
                  [
                      __('Stackable'),
                      !terms.stackable
                          ? __('Not with other vouchers')
                          : isLineKind(terms.kind)
                            ? __('Can be used with other vouchers, and more than once, on the same order')
                            : __('Can be used with other vouchers on the same order'),
                  ],
              ] as [string, string][])),
        [__('How Members Get It'), distributionText.value || __('Not distributed yet')],
    ];
});

/**
 * Distribution (v1.1 `voucher.html`): each Campaign and Automation linked to its page, for staff who manage Campaigns;
 * a Reward as "Points-to-voucher, N points", linked to Points-to-voucher for staff who manage Vouchers; Direct to
 * Wallet as v1.1's row says it (ADR-049).
 */
const distributionRows = computed(() =>
    props.distribution.map((row) => {
        if (row.source === 'wallet') {
            return { source: row.source, label: distributionName('wallet'), text: __('Every eligible member has it'), href: null, record: false };
        }

        // Promo code (v1.1): its shared code, or its unique codes, linking to the Codes tab.
        if (row.source === 'promo_code') {
            const promoCode = props.voucher.promo;
            const text = promoCode?.kind === 'shared' ? (promoCode.code ?? dash) : __(':count single-use codes', { count: formatNumber(promoCode?.count ?? 0) });

            return { source: row.source, label: issueSourceLabel('promo_code'), text, href: `/vouchers/${props.voucher.id}?tab=codes`, record: false };
        }

        if (row.source === 'reward') {
            return { source: row.source, label: distributionName('points'), text: row.points === null ? (row.name ?? dash) : pointsToVoucher(row.points), href: manages.value ? withPeriod('/rewards', periodQuery.value) : null, record: false };
        }

        const carrier = (row.source === 'campaign' || row.source === 'automation') && row.id !== null ? `/${row.source}s/${row.id}` : null;

        return { source: row.source, label: issueSourceLabel(row.source), text: row.name ?? dash, href: carrier && opensCarriers.value ? carrier : null, record: carrier !== null };
    }),
);

// ---- Codes (v1.1 `voucher.html` Code Batches): each batch, the newest first; Codes, Used and New Members sort.

const codeSort = useTableSort(() => props.codes, {
    codes: (batch) => batch.codes,
    used: (batch) => batch.used,
    newMembers: (batch) => batch.newMembers,
});
const codesHref = (batch: VoucherCodeBatchRow): string => `/vouchers/${props.voucher.id}/codes/${batch.id}/download`;

// Only issues before slice 13e skipped Members who held a copy (D3), so the column shows only when one did.
const anySkipped = computed(() => props.issues.some((issue) => issue.alreadyHeld > 0));
const anyCapped = computed(() => props.issues.some((issue) => issue.capped > 0 || issue.atLimit > 0));
// Members left out as they were not among those who can use it (its tiers or Segments).
const anyNotEligible = computed(() => props.issues.some((issue) => issue.notEligible > 0));
</script>

<template>
    <CdpLayout :title="__('Voucher')" :back-href="listHref" :trail="{ list: manages ? __('All Vouchers') : __('Voucher Performance'), href: listHref, kind: __('Voucher'), tile: 'vch', icon: IconTicket, name: voucher.name }">
        <RecordHead :name="voucher.name" kind="vch" :icon="IconTicket" name-test="voucher-name">
            <template #chips>
                <span class="status-chip" :class="voucherStageTone(stage)" :title="stageNote ?? undefined" data-test="voucher-stage">{{ voucherStageLabel(stage) }}</span>
                <span v-if="voucher.promo?.kind === 'shared' && voucher.promo.code" class="tchip font-mono" :title="__('Promo code')" data-test="voucher-promo-code">{{ voucher.promo.code }}</span>
            </template>
            <template v-if="voucher.description" #caption>
                <p data-test="voucher-description">{{ voucher.description }}</p>
            </template>
            <template v-if="primary === 'duplicate'" #actions>
                <button type="button" class="page-btn page-btn--sec" data-test="copy-voucher" @click="act('copy')">{{ __('Duplicate') }}</button>
            </template>
            <template v-else-if="primary" #actions>
                <Link v-if="primary === 'codes'" :href="addCodesHref" class="page-btn" data-test="add-codes">{{ __('Add Codes') }}</Link>
                <Link v-else-if="primary === 'send'" :href="sendHref" class="page-btn" data-test="send-voucher">{{ __('Send in Campaign') }}</Link>
                <Link v-else :href="editHref" class="page-btn" data-test="edit-terms-primary">{{ __('Edit Terms') }}</Link>
                <button v-if="offersTest" type="button" class="page-btn page-btn--sec" data-test="send-test" @click="testing = true">{{ __('Send to Test Members') }}</button>
                <button v-if="pauses && !embedded" type="button" class="page-btn page-btn--sec" data-test="pause-voucher" @click="act('pause')">{{ __('Pause') }}</button>
                <button v-if="resumes && !embedded" type="button" class="page-btn page-btn--sec" data-test="resume-voucher" @click="act('resume')">{{ __('Resume') }}</button>
                <DropdownMenu :modal="false">
                    <DropdownMenuTrigger as-child>
                        <button type="button" class="page-btn page-btn--sec page-btn--icon" :aria-label="__('More actions')" data-test="voucher-more"><IconDots /></button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="min-w-44">
                        <DropdownMenuItem v-if="pauses && embedded" data-test="pause-voucher" @select="act('pause')">{{ __('Pause') }}</DropdownMenuItem>
                        <DropdownMenuItem v-if="resumes && embedded" data-test="resume-voucher" @select="act('resume')">{{ __('Resume') }}</DropdownMenuItem>
                        <DropdownMenuItem v-if="primary !== 'edit'" as-child>
                            <Link :href="editHref" data-test="edit-voucher">{{ voucher.issuedAt ? __('Edit') : __('Edit Terms') }}</Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem data-test="copy-voucher" @select="act('copy')">{{ __('Duplicate') }}</DropdownMenuItem>
                        <template v-if="voucher.status !== 'ended'">
                            <DropdownMenuSeparator />
                            <DropdownMenuItem variant="destructive" data-test="end-voucher" @select="end">{{ __('End Voucher') }}</DropdownMenuItem>
                        </template>
                    </DropdownMenuContent>
                </DropdownMenu>
            </template>
            <template #links>
                <span class="k-vch" :title="__('Offer')" :data-label="__('Offer')" data-test="voucher-offer"><IconTicket aria-hidden="true" /><span>{{ discountText(voucher.terms) }}</span></span>
                <Link v-if="typeHref" :href="typeHref" :title="__('Type: show All Vouchers of this type')" :data-label="__('Type')" data-test="voucher-type-link">
                    <IconTag aria-hidden="true" /><span>{{ voucherTypeLabel(voucher) }}</span>
                </Link>
                <span v-else :title="__('Type')" :data-label="__('Type')" data-test="voucher-type-link"><IconTag aria-hidden="true" /><span>{{ voucherTypeLabel(voucher) }}</span></span>
                <template v-if="distributionText">
                    <Link v-if="distributionHref" :href="distributionHref" :title="__('Distribution: show All Vouchers given this way')" :data-label="__('Distribution')" data-test="voucher-distribution-link">
                        <IconBolt aria-hidden="true" /><span>{{ distributionText }}</span>
                    </Link>
                    <span v-else :title="__('Distribution')" :data-label="__('Distribution')" data-test="voucher-distribution-link"><IconBolt aria-hidden="true" /><span>{{ distributionText }}</span></span>
                </template>
                <template v-if="carriers.length === 1">
                    <RecordLink
                        v-if="opensCarriers"
                        :href="carrierHref(carriers[0])"
                        :name="carriers[0].name"
                        :class="carriers[0].kind === 'campaign' ? 'k-camp' : 'k-auto'"
                        :title="carriers[0].kind === 'campaign' ? __('Campaign') : __('Automation')"
                        :data-label="carriers[0].kind === 'campaign' ? __('Campaign') : __('Automation')"
                        data-test="voucher-carrier-link"
                    >
                        <component :is="carriers[0].kind === 'campaign' ? IconSpeakerphone : IconRefresh" aria-hidden="true" /><span>{{ carriers[0].name }}</span>
                    </RecordLink>
                    <span v-else :class="carriers[0].kind === 'campaign' ? 'k-camp' : 'k-auto'" :data-label="carriers[0].kind === 'campaign' ? __('Campaign') : __('Automation')" data-test="voucher-carrier-link">
                        <component :is="carriers[0].kind === 'campaign' ? IconSpeakerphone : IconRefresh" aria-hidden="true" /><span>{{ carriers[0].name }}</span>
                    </span>
                </template>
                <a
                    v-else-if="carriers.length > 1"
                    :href="withPeriod(`/vouchers/${voucher.id}?tab=campaigns`, periodQuery)"
                    class="k-camp"
                    :title="__('View campaigns sending this voucher')"
                    :data-label="__('Campaigns')"
                    data-test="voucher-carrier-link"
                    @click.prevent="openTab('campaigns')"
                >
                    <IconSpeakerphone aria-hidden="true" /><span>{{ __(':count campaigns', { count: formatNumber(carriers.length) }) }}</span>
                </a>
                <span :title="__('Runs: :note', { note: runs.tip })" :data-label="__('Runs')" data-test="voucher-runs"><IconCalendar aria-hidden="true" /><span>{{ runs.text }}</span></span>
            </template>
            <template #tabs>
                <SegTabs :model-value="tab" :tabs="tabs" :label="__('Voucher')" class="self-start" @update:model-value="openTab" />
            </template>
        </RecordHead>

        <p v-if="statusError" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ statusError }}</p>

        <div v-if="tab === 'performance' && !notYet && period && firstOrderOn" class="flex flex-wrap items-center gap-2">
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare />
        </div>

        <!-- Before it starts (v1.1 `notYet()`): Ready to Issue or Launch Readiness beside the Wallet Preview. -->
        <div v-if="tab === 'performance' && notYet" class="vch-split" data-test="voucher-pre">
            <ReadyCheck :voucher="voucher" :carriers="carriers">
                <template v-if="primary" #actions>
                    <Link v-if="primary === 'codes'" :href="addCodesHref" class="page-btn page-btn--sm" data-test="ready-primary">{{ __('Add Codes') }}</Link>
                    <Link v-else-if="primary === 'send'" :href="sendHref" class="page-btn page-btn--sm" data-test="ready-primary">{{ __('Send in Campaign') }}</Link>
                    <Link v-else :href="editHref" class="page-btn page-btn--sm" data-test="ready-primary">{{ __('Edit Terms') }}</Link>
                    <button v-if="offersTest" type="button" class="page-btn page-btn--sec page-btn--sm" data-test="ready-send-test" @click="testing = true">{{ __('Send to Test Members') }}</button>
                </template>
            </ReadyCheck>
            <aside class="vch-side">
                <WalletPreview v-bind="wallet" />
            </aside>
        </div>

        <template v-else-if="tab === 'performance'">
            <!-- v1.1 `voucher.html` `pausedBanner()`: on Performance, before the figures, with Resume. -->
            <Card v-if="voucher.status === 'paused'" class="midfi-surface vch-paused" data-test="paused-notice">
                <p class="vch-paused-m">
                    <span class="vch-paused-i" aria-hidden="true"><IconPlayerPause /></span>
                    <span>
                        <template v-if="voucher.distribution === 'wallet'">
                            <b>{{ __('Paused.') }}</b>
                            {{ __('It is out of members\' Wallets, and no one can redeem it until you resume it.') }}
                        </template>
                        <template v-else>
                            <b>{{ __('Issuing paused.') }}</b>
                            {{ __('No new copies are being issued; members who already hold this voucher can still redeem it until expiry.') }}
                        </template>
                    </span>
                </p>
                <button v-if="resumes" type="button" class="page-btn page-btn--sec page-btn--sm" data-test="paused-resume" @click="act('resume')">{{ __('Resume') }}</button>
            </Card>
            <Panel v-if="!performance" panel-class="list-card" data-test="not-issued">
                <div v-if="stage === 'ended'" class="empty-state">
                    <b>{{ voucher.issuedAt ? __('No orders') : __('Never sent') }}</b>
                    <p>{{ voucher.issuedAt ? __('It ended before Members used it on an order.') : __('It ended before any Member was given it. Duplicate it to send the same offer.') }}</p>
                </div>
                <div v-else-if="voucher.distribution === 'wallet'" class="empty-state">
                    <b>{{ __('No orders yet') }}</b>
                    <p>{{ __('It is in eligible members\' Wallets. Figures fill in once Members use it on an order.') }}</p>
                </div>
                <div v-else class="empty-state">
                    <b>{{ voucher.issuedAt ? __('No orders yet') : __('Not sent yet') }}</b>
                    <p>{{ voucher.issuedAt ? __('Figures fill in once Members use it on an order.') : __('Send it in a Campaign, an Automation or a Reward to give it to Members.') }}</p>
                    <Link v-if="canSend" :href="sendHref" class="page-btn page-btn--sm">{{ __('Send in Campaign') }}</Link>
                </div>
            </Panel>

            <template v-else>
                <FigureTrendCard
                    :previous-label="comparisonLegend(period)"
                    :title="__('Voucher Trend')"
                    :figures="trendFigures"
                    :points="trendPoints"
                    :label-steps="period ? intervalSteps(period.interval) : undefined"
                    :empty="__('No uses in the chosen dates.')"
                    :compared="comparedLines"
                    :subject="voucher.name"
                    data-test="voucher-trend"
                >
                    <template #compare>
                        <ComparePicker
                            :model-value="picks"
                            :label="__('Compare vouchers')"
                            :search-label="__('Search vouchers')"
                            :items="compareItems"
                            @update:model-value="compare"
                        />
                    </template>
                </FigureTrendCard>

                <div class="@container">
                    <div class="panel-pair">
                        <Panel :title="__('New and Won Back Members')" :description="__('Uses in the chosen dates, by who used it')" data-test="voucher-who">
                            <p v-if="noUses" class="data-tbl-empty">{{ __('No uses in the chosen dates.') }}</p>
                            <p v-else-if="whoParts.length === 0" class="data-tbl-empty">{{ __('Who is won back comes from the nightly build, which could not be read just now.') }}</p>
                            <DistTable v-else :parts="whoParts" :heads="[__('Group'), __('Uses')]" />
                        </Panel>
                        <Panel :title="__('Repeat Orders')" :description="__('Its users who ordered again with no voucher')" data-test="voucher-repeat">
                            <p v-if="noUses" class="data-tbl-empty">{{ __('No uses in the chosen dates.') }}</p>
                            <DistTable v-else :parts="repeatParts" :heads="[__('When'), __('Users')]" />
                        </Panel>
                    </div>
                </div>

                <Panel :title="__('Breakdown')" data-test="voucher-breakdown">
                    <template #actions>
                        <SegmentedSwitch v-model="breakdownBy" :options="breakdownOptions" :aria-label="__('Breakdown')" />
                    </template>

                    <p v-if="breakdownRows.length === 0" class="data-tbl-empty">{{ __('No uses in the chosen dates.') }}</p>
                    <div v-else class="data-tbl-wrap">
                        <table ref="breakdownTable" class="data-tbl data-tbl--list data-tbl--card bd-tbl">
                            <colgroup>
                                <col />
                                <col class="bd-num" />
                                <col class="bd-num" />
                                <col class="bd-share" />
                            </colgroup>
                            <thead>
                                <tr>
                                    <th>{{ breakdownBy === 'channel' ? __('Order Channel') : __('Outlet') }}</th>
                                    <th class="r">{{ __('Used') }}</th>
                                    <th class="r">{{ cash ? __('Value Paid') : __('Discount Given') }}</th>
                                    <th class="r">{{ __('Share') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in breakdownRows" :key="row.key" :data-test="`breakdown-${row.key}`">
                                    <td class="font-semibold">{{ row.name }}</td>
                                    <td class="r tabular-nums">{{ row.used }}</td>
                                    <td class="r tabular-nums">{{ row.discount }}</td>
                                    <td class="r tabular-nums">{{ row.share }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <!-- Under the outlets whenever they are listed, as v1.1's (`voucher.html`). -->
                    <p v-if="breakdownBy === 'outlet' && breakdownRows.length > 0" class="fld-hint" data-test="breakdown-top">{{ __('Top 12 outlets by uses.') }}</p>
                </Panel>
            </template>

            <Panel :title="__('Profile')" :description="__('Since it started')" data-test="voucher-profile">
                <dl ref="profileList" class="review-box">
                    <div class="review-row">
                        <dt>{{ __('Started') }}</dt>
                        <dd>{{ profile.startedOn ? formatDate(profile.startedOn) : __('Not started') }}</dd>
                    </div>
                    <!-- A Voucher Rewards give (v1.1's Claim with points): where, how many exchanges, the points they spent. -->
                    <template v-if="profile.redeemed">
                        <div class="review-row" data-test="profile-redeemed-in">
                            <dt>{{ __('Redeemed In') }}</dt>
                            <dd>
                                <Link v-if="manages" :href="withPeriod('/rewards', periodQuery)" class="text-(--beely-blue)">{{ redeemedIn }}</Link>
                                <template v-else>{{ redeemedIn }}</template>
                            </dd>
                        </div>
                        <div class="review-row">
                            <dt>{{ __('Redemptions') }}</dt>
                            <dd class="tabular-nums">{{ formatNumber(profile.redeemed.redemptions) }}</dd>
                        </div>
                        <div class="review-row">
                            <dt>{{ __('Points Spent') }}</dt>
                            <dd class="tabular-nums">{{ formatNumber(profile.redeemed.pointsSpent) }}</dd>
                        </div>
                    </template>
                    <div v-if="!onlyRedeemed" class="review-row">
                        <dt>{{ __('Vouchers Issued') }}</dt>
                        <dd class="tabular-nums">{{ formatNumber(profile.issued) }}</dd>
                    </div>
                    <div class="review-row">
                        <dt>{{ __('Vouchers Used') }}</dt>
                        <dd class="tabular-nums">{{ formatNumber(profile.used) }}</dd>
                    </div>
                    <div class="review-row">
                        <dt>{{ __('Use Rate') }}</dt>
                        <dd class="tabular-nums">{{ profile.useRate === null ? dash : formatShare(profile.useRate) }}</dd>
                    </div>
                    <!-- A promo Voucher's uses on a Member's first order (v1.1's New Members). -->
                    <div v-if="profile.newMembers !== null" class="review-row" data-test="profile-new-members">
                        <dt :title="__('Uses on a member\'s first order.')">{{ __('New Members') }}</dt>
                        <dd class="tabular-nums">{{ formatNumber(profile.newMembers) }}</dd>
                    </div>
                    <div class="review-row">
                        <dt>{{ __('Outstanding') }}</dt>
                        <dd class="tabular-nums">{{ profile.outstanding === null ? dash : __(':count (issued, not used, still valid)', { count: formatNumber(profile.outstanding) }) }}</dd>
                    </div>
                </dl>
            </Panel>
        </template>

        <!-- Terms (v1.1 `.vterms-g`): what it is and how it is given, beside the Wallet Preview. -->
        <div v-else-if="tab === 'terms'" class="vch-split" data-test="voucher-terms-split">
            <div class="vch-split-main">
                <Panel :title="__('Terms')" :description="__('What Members get and the rules it follows')" data-test="voucher-terms">
                    <template v-if="manages && stage !== 'ended'" #actions>
                        <Link :href="editHref" class="page-btn page-btn--sec page-btn--sm" data-test="edit-terms">{{ __('Edit') }}</Link>
                    </template>
                    <dl class="review-box">
                        <div v-for="[key, value] in termRows" :key="key" class="review-row">
                            <dt>{{ key }}</dt>
                            <dd>{{ value }}</dd>
                        </div>
                    </dl>
                    <p v-if="voucher.issuedAt" class="fld-hint mt-2">{{ __('Issued, so its terms are fixed: only the name, description and caps change. Duplicate it to change them.') }}</p>
                    <p v-else-if="voucher.termsFixed" class="fld-hint mt-2">{{ __('In members\' Wallets, so its terms are fixed: only the name and caps change. Duplicate it to change them.') }}</p>
                    <h3 class="review-h">{{ __('Always On') }}</h3>
                    <ul class="guard">
                        <li v-if="cash">{{ __('Pays the bill after service charge and tax, like cash. Any value left over is forfeited.') }}</li>
                        <li v-else-if="voucher.kind === 'bonus_points'">
                            {{ __('Nothing off the bill: the order earns the extra points at the base rate, whatever the Member\'s tier, once completed. Only orders that earn points can use it.') }}
                        </li>
                        <li v-else>{{ __('Taken off before service charge and tax. One per order, unless it is stackable.') }}</li>
                        <li>{{ __('A voided or fully refunded order gives the copy back.') }}</li>
                    </ul>
                </Panel>

                <Panel :title="__('Distribution')" :description="__('Each can only narrow who can use it')" data-test="voucher-distribution">
                    <dl class="review-box">
                        <div v-for="(row, index) in distributionRows" :key="index" class="review-row" :data-test="`distribution-${row.source}`">
                            <dt>{{ row.label }}</dt>
                            <dd>
                                <RecordLink v-if="row.href && row.record" :href="row.href" :name="row.text" class="text-(--beely-blue)">{{ row.text }}</RecordLink>
                                <Link v-else-if="row.href" :href="row.href" class="text-(--beely-blue)">{{ row.text }}</Link>
                                <template v-else>{{ row.text }}</template>
                            </dd>
                        </div>
                        <div v-if="distribution.length === 0" class="review-row" data-test="not-distributed">
                            <dt>{{ __('Not distributed yet') }}</dt>
                            <dd>
                                <Link v-if="canSend" :href="sendHref" class="text-(--beely-blue)">{{ __('Send in Campaign') }}</Link>
                                <template v-else>{{ dash }}</template>
                            </dd>
                        </div>
                    </dl>
                </Panel>
            </div>
            <aside class="vch-side">
                <WalletPreview v-bind="wallet" />
            </aside>
        </div>

        <!-- Codes (v1.1 `voucher.html`): its code batches, the newest first, each unique one to download (ours). -->
        <Panel v-else-if="tab === 'codes'" :title="__('Code Batches')" :description="__('One batch per place the code is shared')" panel-class="list-card" data-test="voucher-codes">
            <div v-if="codes.length === 0" class="empty-state" data-test="no-codes">
                <b>{{ __('No codes yet') }}</b>
                <p>{{ __('Add a batch of codes for each place you share this voucher.') }}</p>
            </div>
            <div v-else class="data-tbl-wrap">
                <table class="data-tbl data-tbl--list data-tbl--card vch-codes">
                    <thead>
                        <tr>
                            <th>{{ __('Batch') }}</th>
                            <th>{{ __('Kind of Code') }}</th>
                            <SortTh :sort="codeSort" column="codes" class="r">{{ __('Codes') }}</SortTh>
                            <SortTh :sort="codeSort" column="used" class="r">{{ __('Used') }}</SortTh>
                            <SortTh :sort="codeSort" column="newMembers" class="r">{{ __('New Members') }}</SortTh>
                            <th v-if="manages"><span class="sr-only">{{ __('Download') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="batch in codeSort.rows.value" :key="batch.id" :data-test="`code-batch-${batch.id}`">
                            <td :class="{ 'font-mono': batch.kind === 'shared' }" class="font-semibold">{{ codeBatchLabel(batch) }}</td>
                            <td>{{ codeKindLabel(batch.kind) }}</td>
                            <td class="r tabular-nums">{{ batch.kind === 'shared' ? __('One code') : formatNumber(batch.codes) }}</td>
                            <td class="r tabular-nums">{{ formatNumber(batch.used) }}</td>
                            <td class="r tabular-nums">{{ formatNumber(batch.newMembers) }}</td>
                            <td v-if="manages" class="r">
                                <a v-if="batch.kind === 'unique'" :href="codesHref(batch)" class="page-btn page-btn--sec page-btn--sm" download :data-test="`code-batch-download-${batch.id}`">{{ __('Download') }}</a>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Panel>

        <Panel v-else-if="tab === 'campaigns'" :title="__('Campaigns Sending It')" :description="__('Each campaign that carries this voucher')" panel-class="list-card" data-test="voucher-campaigns">
            <!-- A Direct to Wallet Voucher is in no campaign: every member it is for has it (ADR-049). -->
            <div v-if="carrierRows.length === 0 && voucher.distribution === 'wallet'" class="empty-state" data-test="no-campaigns">
                <b>{{ __('In members\' Wallets, not in campaigns') }}</b>
                <p>{{ __('Every eligible member has it in their Wallet while it runs; no campaign sends it.') }}</p>
            </div>
            <div v-else-if="carrierRows.length === 0" class="empty-state" data-test="no-campaigns">
                <b>{{ __('Not in a campaign yet') }}</b>
                <p>{{ __('Send it in a campaign to give it to a segment.') }}</p>
                <Link v-if="canSend" :href="`/campaigns/create?voucher=${voucher.id}`" class="page-btn page-btn--sm">{{ __('Send in Campaign') }}</Link>
            </div>
            <div v-else class="data-tbl-wrap">
                <table class="data-tbl data-tbl--list data-tbl--card vch-carriers">
                    <thead>
                        <tr>
                            <th>{{ __('Campaign') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Type') }}</th>
                            <th class="r">{{ __('Issued') }}</th>
                            <th class="r">{{ __('Used') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in carrierRows" :key="row.key" :class="{ 'data-tbl-opens': opensCarriers }" :data-test="`carrier-${row.key}`" @click="openCarrier(row.href, $event)">
                            <td>
                                <RecordLink v-if="opensCarriers" :href="row.href" :name="row.name" class="seg-name">
                                    <span class="id-tile" :class="row.kind === 'campaign' ? 'id-tile--camp' : 'id-tile--auto'" aria-hidden="true">
                                        <component :is="row.kind === 'campaign' ? IconSpeakerphone : IconRefresh" />
                                    </span>
                                    <b>{{ row.name }}</b>
                                </RecordLink>
                                <span v-else class="seg-name">
                                    <span class="id-tile" :class="row.kind === 'campaign' ? 'id-tile--camp' : 'id-tile--auto'" aria-hidden="true">
                                        <component :is="row.kind === 'campaign' ? IconSpeakerphone : IconRefresh" />
                                    </span>
                                    <b>{{ row.name }}</b>
                                </span>
                            </td>
                            <td>
                                <span class="status-chip" :class="row.tone">{{ row.status }}</span>
                            </td>
                            <td>
                                <span class="tchip">{{ row.type }}</span>
                            </td>
                            <td class="r tabular-nums">{{ row.issued }}</td>
                            <td class="r tabular-nums">{{ row.used }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Panel>

        <Panel v-else :title="__('Issues')" :description="voucher.distribution === 'wallet' ? __('The copies made as orders held it, and any test sends, the latest first') : __('Each time a Campaign, an Automation, a Reward or staff gave it, the latest first')" panel-class="list-card" data-test="voucher-issues">
            <div v-if="issues.length === 0 && voucher.distribution === 'wallet'" class="empty-state" data-test="no-issues">
                <b>{{ __('No copies made yet') }}</b>
                <p>{{ __('Every eligible member has it in their Wallet. A copy is made when an order holds it.') }}</p>
            </div>
            <div v-else-if="issues.length === 0" class="empty-state" data-test="no-issues">
                <b>{{ __('Not issued yet') }}</b>
                <p>{{ __('Send it in a Campaign or an Automation to put it in Members\' Wallets.') }}</p>
            </div>
            <div v-else class="data-tbl-wrap">
                <table class="data-tbl data-tbl--list data-tbl--card used-tbl">
                    <thead>
                        <tr>
                            <th>{{ __('Issued') }}</th>
                            <th>{{ __('Issued by') }}</th>
                            <th class="r">{{ __('Members') }}</th>
                            <th class="r">{{ __('New copies') }}</th>
                            <th v-if="anySkipped" class="r">{{ __('Skipped, still holding one') }}</th>
                            <th v-if="anyCapped" class="r">{{ __('Skipped at the cap') }}</th>
                            <th v-if="anyNotEligible" class="r">{{ __('Skipped, can\'t use it') }}</th>
                            <th>{{ __('Staff') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="issue in issues" :key="issue.id" :data-test="`issue-${issue.id}`">
                            <td class="text-(--ink3)">{{ formatDateTime(issue.at) }}</td>
                            <td>
                                <span class="font-semibold text-(--ink)">{{ issue.sourceName }}</span>
                                <span class="block text-(length:--fs-xs) text-(--ink3)">{{ issueSourceLabel(issue.source) }}</span>
                            </td>
                            <td class="r tabular-nums">{{ formatNumber(issue.members) }}</td>
                            <td class="r tabular-nums">{{ formatNumber(issue.issued) }}</td>
                            <td v-if="anySkipped" class="r tabular-nums">{{ formatNumber(issue.alreadyHeld) }}</td>
                            <td v-if="anyCapped" class="r tabular-nums">{{ formatNumber(issue.capped + issue.atLimit) }}</td>
                            <td v-if="anyNotEligible" class="r tabular-nums">{{ formatNumber(issue.notEligible) }}</td>
                            <td class="text-(--ink3)">{{ issue.by ?? dash }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Panel>

        <SendTestDialog v-if="offersTest" v-model:open="testing" :voucher-id="voucher.id" :phones="testPhones" :can-add-phone="canAddTestPhone" :blocked="testBlocked" />
    </CdpLayout>
</template>
