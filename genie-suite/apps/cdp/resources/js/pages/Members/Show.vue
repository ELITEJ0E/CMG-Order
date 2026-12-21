<script setup lang="ts">
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@genie/ui/components/dropdown-menu';
import { Link } from '@inertiajs/vue3';
import { IconCalendar, IconChevronRight, IconDots, IconStar, IconUser, IconUsers } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import { rhythmLabel } from '@/analytics';
import TrendChart from '@/components/charts/TrendChart.vue';
import type { TrendLine } from '@/components/charts/TrendChart.vue';
import RecordLink from '@/components/list/RecordLink.vue';
import AdjustPointsDialog from '@/components/member/AdjustPointsDialog.vue';
import AnonymiseMemberDialog from '@/components/member/AnonymiseMemberDialog.vue';
import ChangeTierDialog from '@/components/member/ChangeTierDialog.vue';
import DoNotMarketDialog from '@/components/member/DoNotMarketDialog.vue';
import MemberOrders from '@/components/member/MemberOrders.vue';
import PointsTab from '@/components/member/PointsTab.vue';
import ReferralsTab from '@/components/member/ReferralsTab.vue';
import ReplaceMobileDialog from '@/components/member/ReplaceMobileDialog.vue';
import ConsentChip from '@/components/page/ConsentChip.vue';
import type { ConsentStatus } from '@/components/page/ConsentChip.vue';
import HoverTip from '@/components/page/HoverTip.vue';
import KpiCard from '@/components/page/KpiCard.vue';
import Panel from '@/components/page/Panel.vue';
import RankTable from '@/components/page/RankTable.vue';
import type { RankRow } from '@/components/page/RankTable.vue';
import RecordHead from '@/components/page/RecordHead.vue';
import SegTabs from '@/components/page/SegTabs.vue';
import StageChip from '@/components/page/StageChip.vue';
import TipLabel from '@/components/page/TipLabel.vue';
import { xsrfToken } from '@/http';
import { __, formatDecimal, formatMoney, formatNumber, formatPercent, formatShortDate, formatShortDateTime } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import {
    channelLabel,
    formatPhone,
    genderLabel,
    addressLabel,
    addressLines,
    stateLabel,
    joinSourceLabel,
    orderTypeLabel,
    requestViaLabel,
} from '@/members';
import { salesChannelLabel } from '@/segments';
import { rhythmBasis, termLabel, termTip } from '@/terms';
import { dayPartLabel, paymentLabel } from '@/transactions';
import { countAxis, FIGURE_COLORS, MONTH_STEPS, monthPoints as monthPointsOf } from '@/trend';
import type {
    CurrentConsent,
    DoNotMarket,
    JoinSource,
    MemberAddress,
    MemberEngagement,
    MemberItems,
    MemberMonth,
    MemberOrderPage,
    MemberPoints,
    MemberPreferences,
    MemberProfile,
    OrderNames,
    PushDeviceRow,
    ReferralsPanelData,
    WalletCopy,
} from '@/types/cdp';

/**
 * A Member's profile (slice 15, D11 to D15, D3; CDP prototype v1.1 `member.html`): the white record header (their
 * initials, the mobile number as the heading, their stage, the links row), the tabs, four figures under them. Overview holds every field of theirs in groups, their orders by month and what they order;
 * Orders every order, a page at a time; Points (Points and Vouchers with the Mobile App) their Points Ledger, what they used, their ledger entries and Wallet. The CDP's Activity tab is gone (HITL 12, 50): the Consent history,
 * phones, the messages sent them and the audit trail are in the Member's data export.
 */
const props = defineProps<{
    member: MemberProfile & { joinSource: JoinSource; joinedOutletId: string | null; joinedAt: string };
    /** All Members with the filters, sort and page it was left on (D4). */
    back: string;
    /** The business day the profile is read on (`Y-m-d`). */
    asOf: string;
    engagement: MemberEngagement;
    preferences: MemberPreferences;
    /** Every order of theirs, voided ones included, newest first. */
    orders: MemberOrderPage;
    /** What they order, from the lines of their orders not voided (D13). */
    items: MemberItems;
    /** Their orders not voided each month, the last twelve. */
    months: MemberMonth[];
    /** The latest copies in their Wallet, with the total (D3). */
    wallet: { total: number; latest: WalletCopy[] };
    names: OrderNames;
    consent: CurrentConsent[];
    /** Marked Do Not Direct Market by staff (HITL 10a), while no channel is granted again. */
    doNotMarket: DoNotMarket | null;
    /** WhatsApp last said their number is not on WhatsApp. */
    notOnWhatsapp: boolean;
    /** The phones they use the app on (slice 9c); null when the Tenant has no mobile app. */
    devices: PushDeviceRow[] | null;
    points: MemberPoints;
    /** The delivery addresses they keep in the app (HITL 11), the primary first. */
    addresses: MemberAddress[];
    can: { edit: boolean; export: boolean; delete: boolean; adjustPoints: boolean };
    /** Who referred them and the friends they referred (D5); null when the Tenant has no mobile app. */
    referrals: ReferralsPanelData | null;
}>();

const dash = '—';
const money = (sen: number | null): string => (sen === null ? dash : formatMoney(sen, 'MYR'));
const outletName = (id: string | null): string => (id === null ? dash : (props.names.outlets[id] ?? id));
/** Every date on the page as the CDP's short date (v1.1): no year in the business day's own. */
const shortDate = (value: string): string => formatShortDate(value, props.asOf);
const date = (value: string | null): string => (value === null ? dash : shortDate(value));
/** Their tier's earn rate now, as a multiple per RM 1 (×1.5), for Points Earned's tip. */
const earning = computed(() => (props.points.tier && props.points.earnRate !== null ? { tier: props.points.tier.name, rate: props.points.earnRate / 1_000_000 } : null));
const phone = computed(() => formatPhone(props.member.phone));
/** The tile in a slide-in's title bar (v1.1 `slidein.js`): the first letters of the Member's first two names. */
const initials = computed(() =>
    (props.member.name ?? '')
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word.charAt(0))
        .join('')
        .toUpperCase(),
);
/** City and State are their primary address's (HITL 11). */
const primaryAddress = computed(() => props.addresses.find((address) => address.primary) ?? null);

/** The tabs (Ivy, 13 Nov); Referrals with the Mobile App (D5). */
type Tab = 'overview' | 'orders' | 'points' | 'referrals';
const tabs = computed(() => [
    { key: 'overview', label: __('Overview') },
    { key: 'orders', label: __('Orders') },
    // v1.1: "Points and Vouchers" with the Mobile App, where Vouchers are claimed with points; "Points" without.
    { key: 'points', label: props.devices !== null ? __('Points and Vouchers') : __('Points') },
    ...(props.referrals ? [{ key: 'referrals', label: __('Referrals') }] : []),
]);
const TABS: Tab[] = ['overview', 'orders', 'points', ...(props.referrals ? (['referrals'] as Tab[]) : [])];

function tabInUrl(): Tab {
    const tab = new URLSearchParams(window.location.search).get('tab');

    return TABS.includes(tab as Tab) ? (tab as Tab) : 'overview';
}

const tab = ref<Tab>(tabInUrl());

// The tab rides in the URL, so a reload, an order page and the way back from an order keep it.
watch(tab, (next) => {
    const url = new URL(window.location.href);

    if (next === 'overview') {
        url.searchParams.delete('tab');
    } else {
        url.searchParams.set('tab', next);
    }

    window.history.replaceState(window.history.state, '', url);
});

/** Status's tip on the stage chip: the stage's rule, and the rhythm it was judged on (v1.1 `BASIS`). */
const statusTip = computed(() => termTip('status', { stage: props.engagement.stage, basis: rhythmBasis(props.engagement.usualGap) }));

/** Their tier's earn rate as a multiple per RM 1 (×1.5), for the Tier link's tip. */
const tierRate = computed(() => (props.points.earnRate === null ? undefined : props.points.earnRate / 1_000_000));

/** How they joined, for the Joined link's tip: "Signed up at POS at HH-BANGSAR". */
const joinedHow = computed(() => {
    const how = joinSourceLabel(props.member.joinSource);

    return props.member.joinedOutletId ? __(':how at :outlet', { how, outlet: outletName(props.member.joinedOutletId) }) : how;
});

/** The four figures (the prototype folds Points Expiring into Points Held, 17 Nov), their words from the term registry. */
const kpis = computed(() => {
    const e = props.engagement;
    const p = props.points;

    return [
        { key: 'orders', label: termLabel('orders'), tooltip: termTip('orders'), value: formatNumber(e.visits), sub: __('all time') },
        { key: 'sales', label: termLabel('sales'), tooltip: termTip('sales'), value: money(e.spent), sub: __('all time') },
        { key: 'aov', label: termLabel('aov'), tooltip: termTip('aov'), value: money(e.averageSpend), sub: __('all time') },
        {
            key: 'points',
            label: termLabel('pointsHeld'),
            tooltip: termTip('pointsHeld', { asAt: shortDate(props.asOf), nextExpiry: p.expiring ? shortDate(p.expiring.on) : undefined }),
            value: formatNumber(p.balance),
            sub: !p.enabled
                ? __('Loyalty is off')
                : p.expiring
                  ? __(':points expire on :date', { points: formatNumber(p.expiring.points), date: shortDate(p.expiring.on) })
                  : __('none expiring soon'),
        },
    ];
});

/** Whether they use the app on a phone that can still be reached; null when the Tenant has no mobile app. */
const appActive = computed(() => (props.devices === null ? null : props.devices.some((device) => device.inactiveAt === null)));

/**
 * The broadcast channels a Campaign can reach them on (v1.1 `member.html`, `member-data.js` `reachBy`): SMS, WhatsApp,
 * and push when the Tenant has the app, the usable ones as chips and each other one a line saying why not. With no
 * channel agreed at all, one word for it.
 */
const reach = computed(() => {
    const granted = (channel: CurrentConsent['channel']): boolean => props.consent.find((row) => row.channel === channel)?.granted === true;
    const rows: { channel: 'sms' | 'whatsapp' | 'push'; ok: boolean; no: string }[] = [
        { channel: 'sms', ok: granted('sms'), no: __('No SMS: no marketing consent') },
        {
            channel: 'whatsapp',
            ok: granted('whatsapp') && !props.notOnWhatsapp,
            no: granted('whatsapp') ? __('No WhatsApp: number not on WhatsApp') : __('No WhatsApp: no marketing consent'),
        },
    ];

    if (props.devices !== null) {
        rows.push({ channel: 'push', ok: granted('push') && appActive.value === true, no: granted('push') ? __('No app push: no phone with the app') : __('No app push: no marketing consent') });
    }

    return { ok: rows.filter((row) => row.ok), no: rows.filter((row) => !row.ok) };
});

/** The channels they agreed to be sent marketing on, as last recorded, or none. */
const marketing = computed(() => {
    const agreed = props.consent.filter((row) => row.granted === true).map((row) => channelLabel(row.channel));

    return agreed.length === 0 ? null : agreed.join(', ');
});

/** Marketing as v1.1's consent chip says it (`member.html`): consented to any channel, Do Not Direct Market, or none. */
const consentStatus = computed<ConsentStatus>(() => (marketing.value !== null ? 'consented' : props.doNotMarket ? 'do_not_market' : 'none'));

const visitCadence = computed(() => {
    const e = props.engagement;

    if (e.usualGap === null) {
        return null;
    }

    const gap = e.usualGap === 1 ? __('1 day') : __(':count days', { count: formatDecimal(e.usualGap) });

    return __(':rhythm, every :gap', { rhythm: rhythmLabel(e.rhythm), gap });
});

/** The app on a phone they still use: when they last used it, or none. */
const appAccount = computed(() => {
    const active = (props.devices ?? []).filter((device) => device.inactiveAt === null).map((device) => device.lastActiveAt).sort();

    return active.length === 0 ? null : __('Yes, last used :date', { date: shortDate(active[active.length - 1]) });
});

/** Days since a day, as people say it. */
function daysAgo(days: number): string {
    if (days <= 0) {
        return __('today');
    }

    return days === 1 ? __('yesterday') : __(':count days ago', { count: formatNumber(days) });
}

const preferenceFacts = computed(() => {
    const p = props.preferences;
    const share = p.favouriteOutletShare === null ? '' : ` (${__(':share of orders', { share: formatPercent(p.favouriteOutletShare) })})`;

    return [
        { label: __('Preferred Day Part'), tip: undefined, value: p.mainDayPart === null ? dash : dayPartLabel(p.mainDayPart) },
        { label: __('Preferred Order Type'), tip: undefined, value: p.mainOrderType === null ? dash : orderTypeLabel(p.mainOrderType) },
        { label: __('Preferred Payment'), tip: undefined, value: p.mainPayment === null ? dash : paymentLabel(p.mainPayment) },
        { label: termLabel('prefOutlet'), tip: termTip('prefOutlet'), value: p.favouriteOutlet === null ? dash : `${outletName(p.favouriteOutlet)}${share}` },
        { label: termLabel('prefChannel'), tip: termTip('prefChannel'), value: p.mainChannel === null ? dash : salesChannelLabel(p.mainChannel) },
    ];
});

/** Orders by Month: a point a month, the last this month, so far. */
const monthPoints = computed(() => monthPointsOf(props.months.map((row) => row.month)));
const monthLines = computed<TrendLine[]>(() => [
    { key: 'orders', label: __('Orders'), color: FIGURE_COLORS[0], values: props.months.map((row) => row.orders), format: formatNumber },
]);

/** What They Order (v1.1 `rankBars`): an item's ID until the menu's names reach the CDP (slice 12d, D1), on a bar of its orders. */
const itemName = (id: string): string => props.names.items[id] ?? id;
const itemRows = computed<RankRow[]>(() => {
    const top = Math.max(...props.items.top.map((row) => row.orders), 0);

    return props.items.top.map((row) => ({
        key: row.item,
        name: itemName(row.item),
        bar: top === 0 ? 0 : row.orders / top,
        value: formatNumber(row.orders),
        support: formatPercent(row.share),
        href: null,
    }));
});

const adjusting = ref(false);
const changingTier = ref(false);
/** Change Tier (HITL 62) goes with Adjust Points' permission, while the programme is on. */
const canChangeTier = computed(() => props.can.adjustPoints && props.points.tiers.length > 0);
const anonymising = ref(false);
const doNotMarketOpen = ref(false);
const replacingPhone = ref(false);
const exporting = ref(false);
const exportFailed = ref(false);
const hasMore = computed(() => canChangeTier.value || props.can.edit || props.can.export || props.can.delete);

/** Download the Member's data as JSON; the export is recorded in their audit trail. */
async function exportData(): Promise<void> {
    exporting.value = true;
    exportFailed.value = false;

    try {
        const response = await fetch(`/members/${props.member.id}/export`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
        });

        if (!response.ok) {
            throw new Error(`Export failed: ${response.status}`);
        }

        const url = URL.createObjectURL(await response.blob());
        const link = Object.assign(document.createElement('a'), { href: url, download: `member-${props.member.id}.json` });
        link.click();
        URL.revokeObjectURL(url);
    } catch {
        exportFailed.value = true;
    } finally {
        exporting.value = false;
    }
}
</script>

<template>
    <CdpLayout :title="__('Member')" :back-href="back" :trail="{ list: __('All Members'), href: '/members', kind: __('Member'), tile: 'grey', icon: IconUser, name: phone }">
        <RecordHead :name="phone" kind="grey" :icon="IconUser" :initials="initials || undefined" name-test="member-heading">
            <template #chips>
                <HoverTip :tip="statusTip">
                    <StageChip :stage="engagement.stage" tabindex="0" data-test="member-stage" />
                </HoverTip>
            </template>
            <template v-if="can.adjustPoints || hasMore" #actions>
                <button v-if="can.adjustPoints" type="button" class="page-btn page-btn--sec page-btn--sm" data-test="adjust-points" @click="adjusting = true">{{ __('Adjust Points') }}</button>
                <DropdownMenu v-if="hasMore" :modal="false">
                    <DropdownMenuTrigger as-child>
                        <button type="button" class="page-btn page-btn--sec page-btn--sm page-btn--icon" :aria-label="__('More actions')" :title="__('More actions')" data-test="member-more">
                            <IconDots />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="min-w-52">
                        <DropdownMenuItem v-if="canChangeTier" data-test="change-tier" @select="changingTier = true">{{ __('Change Tier') }}</DropdownMenuItem>
                        <DropdownMenuItem v-if="can.edit && marketing !== null" data-test="do-not-market" @select="doNotMarketOpen = true">{{ __('Do Not Direct Market') }}</DropdownMenuItem>
                        <DropdownMenuItem v-else-if="can.edit && doNotMarket" data-test="allow-marketing" @select="doNotMarketOpen = true">{{ __('Allow Marketing Again') }}</DropdownMenuItem>
                        <DropdownMenuItem v-if="can.edit" data-test="replace-phone" @select="replacingPhone = true">{{ __('Replace Mobile Number') }}</DropdownMenuItem>
                        <DropdownMenuItem v-if="can.export" :disabled="exporting" data-test="export-member" @select="exportData">{{ __('Export Data') }}</DropdownMenuItem>
                        <template v-if="can.delete">
                            <DropdownMenuSeparator v-if="canChangeTier || can.edit || can.export" />
                            <DropdownMenuItem variant="destructive" data-test="anonymise-member" @select="anonymising = true">{{ __('Anonymise') }}</DropdownMenuItem>
                        </template>
                    </DropdownMenuContent>
                </DropdownMenu>
            </template>
            <template #links>
                <span v-if="member.name" class="k-mem" :title="__('Name')" :data-label="__('Name')" data-test="member-name-link"><IconUser aria-hidden="true" /><span>{{ member.name }}</span></span>
                <RecordLink
                    v-if="points.tier"
                    :href="`/loyalty/tiers/${points.tier.code}`"
                    :name="points.tier.name"
                    :title="__('Open tier (:tip)', { tip: termTip('tier', { rate: tierRate }) })"
                    class="k-tier"
                    :data-label="termLabel('tier')"
                    data-test="member-tier-link"
                >
                    <IconStar aria-hidden="true" /><span>{{ points.tier.name }}</span>
                </RecordLink>
                <span :title="joinedHow" :data-label="termLabel('joined')" data-test="member-joined-link">
                    <IconCalendar aria-hidden="true" /><span>{{ __('Joined :date', { date: shortDate(member.joinedAt) }) }}</span>
                </span>
                <a v-if="referrals && referrals.total > 0" href="?tab=referrals" :title="__('Open Referrals tab')" :data-label="__('Referrals')" data-test="member-referrals-link" @click.prevent="tab = 'referrals'">
                    <IconUsers aria-hidden="true" /><span>{{ __(':count successful', { count: formatNumber(referrals.successful) }) }}</span>
                </a>
                <template v-if="referrals?.referredBy">
                    <span v-if="referrals.referredBy.referrer.anonymised" class="k-mem" :title="termLabel('referredBy')" :data-label="termLabel('referredBy')" data-test="member-referred-by-link">
                        <IconUser aria-hidden="true" /><span>{{ __('Anonymised member') }}</span>
                    </span>
                    <RecordLink
                        v-else
                        :href="`/members/${referrals.referredBy.referrer.id}`"
                        :name="referrals.referredBy.referrer.name ?? referrals.referredBy.referrer.code"
                        class="k-mem"
                        :title="__('Open the member who referred them')"
                        :data-label="termLabel('referredBy')"
                        data-test="member-referred-by-link"
                    >
                        <IconUser aria-hidden="true" /><span>{{ referrals.referredBy.referrer.name ?? referrals.referredBy.referrer.code }}</span>
                    </RecordLink>
                </template>
            </template>
            <template #tabs>
                <SegTabs v-model="tab" :tabs="tabs" :label="__('Member')" class="self-start" />
            </template>
        </RecordHead>

        <p v-if="exportFailed" class="text-(length:--fs-sm) text-(--danger)">{{ __('The export could not be downloaded. Try again.') }}</p>

        <div class="@container">
            <div class="kpi-grid" data-test="kpis">
                <KpiCard v-for="kpi in kpis" :key="kpi.key" :label="kpi.label" :tooltip="kpi.tooltip" :value="kpi.value" :sub="kpi.sub" :data-test="`kpi-${kpi.key}`" />
            </div>
        </div>

        <template v-if="tab === 'overview'">
            <Panel :title="__('Profile')" :description="__('Contact, consent, habits and sign-up, as at :date', { date: shortDate(asOf) })" data-test="profile">
                <div class="@container">
                    <section class="facts-group" data-test="profile-identity">
                        <h3>{{ __('Identity') }}</h3>
                        <dl class="detail-facts detail-facts--4">
                            <div>
                                <dt>{{ __('Member ID') }}</dt>
                                <dd class="tabular-nums">{{ member.code }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('Name') }}</dt>
                                <dd>{{ member.name ?? dash }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('Birthday') }}</dt>
                                <dd>{{ date(member.birthday) }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('Gender') }}</dt>
                                <dd>{{ member.gender ? genderLabel(member.gender) : dash }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('City') }}</dt>
                                <dd data-test="city">{{ primaryAddress?.city ?? dash }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('State') }}</dt>
                                <dd data-test="state">{{ primaryAddress ? stateLabel(primaryAddress.state) : dash }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('Addresses') }}</dt>
                                <dd class="tabular-nums">{{ formatNumber(addresses.length) }}</dd>
                            </div>
                        </dl>
                    </section>

                    <section class="facts-group" data-test="profile-consent">
                        <h3>{{ __('Consent') }}</h3>
                        <dl class="detail-facts detail-facts--4">
                            <div>
                                <dt><TipLabel :tip="termTip('marketing')">{{ termLabel('marketing') }}</TipLabel></dt>
                                <dd data-test="marketing">
                                    <ConsentChip :status="consentStatus" :title="marketing ?? undefined" />
                                    <span v-if="consentStatus === 'do_not_market' && doNotMarket" class="mt-1 block text-(length:--fs-sm) text-(--ink3)" data-test="do-not-market-info">{{
                                        __(':via, recorded by :by on :date', { via: requestViaLabel(doNotMarket.via), by: doNotMarket.by ?? __('staff'), date: shortDate(doNotMarket.at) })
                                    }}</span>
                                </dd>
                            </div>
                            <div>
                                <dt><TipLabel :tip="termTip('canMessage', { app: devices !== null })">{{ termLabel('canMessage') }}</TipLabel></dt>
                                <dd data-test="reach">
                                    <span v-if="reach.ok.length === 0 && marketing === null" class="text-(--ink3)">{{
                                        doNotMarket ? __('None (marked Do Not Direct Market)') : __('None (no marketing consent)')
                                    }}</span>
                                    <template v-else>
                                        <span v-if="reach.ok.length > 0" class="reach-chips">
                                            <span v-for="row in reach.ok" :key="row.channel" class="fact-pill" :data-test="`reach-${row.channel}`">{{
                                                row.channel === 'push' ? __('App push') : channelLabel(row.channel)
                                            }}</span>
                                        </span>
                                        <span v-else class="text-(--ink3)">{{ __('None') }}</span>
                                        <span v-for="row in reach.no" :key="row.channel" class="reach-no" :data-test="`reach-no-${row.channel}`">{{ row.no }}</span>
                                    </template>
                                </dd>
                            </div>
                            <div>
                                <dt><TipLabel :tip="termTip('mobile')">{{ termLabel('mobile') }}</TipLabel></dt>
                                <dd class="tabular-nums font-semibold" data-test="member-phone">{{ phone }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('Email') }}</dt>
                                <dd class="break-all">{{ member.email ?? dash }}</dd>
                            </div>
                        </dl>
                    </section>

                    <section class="facts-group" data-test="profile-engagement">
                        <h3>{{ __('Engagement') }}</h3>
                        <dl class="detail-facts detail-facts--4">
                            <div>
                                <dt>{{ __('First Order') }}</dt>
                                <dd>{{ date(engagement.firstVisit) }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('Last Seen') }}</dt>
                                <dd>{{ engagement.quietDays === null ? dash : daysAgo(engagement.quietDays) }}</dd>
                            </div>
                            <div>
                                <dt><TipLabel :tip="termTip('cadence')">{{ termLabel('cadence') }}</TipLabel></dt>
                                <dd>
                                    <template v-if="visitCadence">{{ visitCadence }}</template>
                                    <span v-else class="text-(--ink3)">{{ __('Too few orders to measure') }}</span>
                                </dd>
                            </div>
                            <div v-if="devices !== null" data-test="app-account">
                                <dt><TipLabel :tip="termTip('app')">{{ termLabel('app') }}</TipLabel></dt>
                                <dd>
                                    <template v-if="appAccount">{{ appAccount }}</template>
                                    <span v-else class="text-(--ink3)">{{ __('No app account') }}</span>
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <details class="facts-group" data-test="profile-preferences">
                        <summary><IconChevronRight />{{ __('Preferences') }}</summary>
                        <p class="mb-2 text-(length:--fs-sm) text-(--ink3)" data-test="preferences-as-of">
                            {{ preferences.asOf ? __('From their orders in the last 364 days, as of :date.', { date: shortDate(preferences.asOf) }) : __('Not known yet: the warehouse has not built them.') }}
                        </p>
                        <dl class="detail-facts detail-facts--4">
                            <div v-for="fact in preferenceFacts" :key="fact.label">
                                <dt>
                                    <TipLabel v-if="fact.tip" :tip="fact.tip">{{ fact.label }}</TipLabel>
                                    <template v-else>{{ fact.label }}</template>
                                </dt>
                                <dd>{{ fact.value }}</dd>
                            </div>
                        </dl>
                    </details>

                    <details class="facts-group" data-test="profile-joined">
                        <summary><IconChevronRight />{{ __('Sign-up') }}</summary>
                        <dl class="detail-facts detail-facts--4" data-test="member-joined">
                            <div>
                                <dt><TipLabel :tip="termTip('joined')">{{ __('Joined Date') }}</TipLabel></dt>
                                <dd>{{ formatShortDateTime(member.joinedAt, asOf) }}</dd>
                            </div>
                            <div>
                                <dt><TipLabel :tip="termTip('acqSource')">{{ termLabel('acqSource') }}</TipLabel></dt>
                                <dd>{{ joinSourceLabel(member.joinSource) }}</dd>
                            </div>
                            <div>
                                <dt><TipLabel :tip="termTip('acqOutlet')">{{ termLabel('acqOutlet') }}</TipLabel></dt>
                                <dd>
                                    <template v-if="member.joinedOutletId">{{ outletName(member.joinedOutletId) }}</template>
                                    <span v-else class="text-(--ink3)">{{ __('Online, not tied to an outlet') }}</span>
                                </dd>
                            </div>
                            <div v-if="referrals?.referredBy" data-test="member-referred-by">
                                <dt><TipLabel :tip="termTip('referredBy')">{{ termLabel('referredBy') }}</TipLabel></dt>
                                <dd>
                                    <span v-if="referrals.referredBy.referrer.anonymised">{{ __('Anonymised member') }}</span>
                                    <Link v-else :href="`/members/${referrals.referredBy.referrer.id}?tab=referrals&friend=${referrals.referredBy.id}`" class="hover:underline">
                                        {{ referrals.referredBy.referrer.name ?? referrals.referredBy.referrer.code }}
                                    </Link>
                                </dd>
                            </div>
                        </dl>
                    </details>
                </div>
            </Panel>

            <div class="grid items-start gap-4 lg:grid-cols-2">
                <Panel :title="__('Orders by Month')" :description="__('Their orders each month, the last 12 months')" data-test="orders-by-month">
                    <TrendChart
                        :points="monthPoints"
                        :label-steps="MONTH_STEPS"
                        :so-far="monthPoints.length - 1"
                        :lines="monthLines"
                        :axis-label="countAxis"
                        :legend="false"
                        :label="__('Their orders each month, the last 12 months')"
                    />
                </Panel>

                <Panel
                    :title="__('What They Order')"
                    :description="
                        items.orders === 0
                            ? __('Nothing ordered yet')
                            : items.orders === 1
                              ? __('Top :count items across 1 order, all time', { count: formatNumber(items.top.length) })
                              : __('Top :count items across :orders orders, all time', { count: formatNumber(items.top.length), orders: formatNumber(items.orders) })
                    "
                    data-test="top-items"
                >
                    <p v-if="items.orders === 0" class="data-tbl-empty">
                        {{ orders.total === 0 ? __('This Member has never ordered.') : __('None of their orders kept their items.') }}
                    </p>
                    <RankTable v-else :rows="itemRows" :heads="[__('Item'), __('Orders'), __('Share')]" />
                </Panel>
            </div>

            <Panel
                :title="__('Delivery Addresses')"
                :description="addresses.length === 1 ? __('1 address on record') : __(':count addresses on record', { count: formatNumber(addresses.length) })"
                data-test="delivery-addresses"
            >
                <p v-if="addresses.length === 0" class="data-tbl-empty">{{ __('They have not added a delivery address in the app.') }}</p>
                <div v-else class="addr-list">
                    <div v-for="address in addresses" :key="address.id" class="addr" :data-test="`address-${address.id}`">
                        <div class="addr-h">
                            <b>{{ addressLabel(address.label) }}</b>
                            <span v-if="address.primary" class="fact-pill" data-test="address-primary">{{ __('Primary') }}</span>
                        </div>
                        <p class="addr-b">{{ addressLines(address).join(', ') }}</p>
                    </div>
                </div>
            </Panel>
        </template>

        <MemberOrders v-else-if="tab === 'orders'" :orders="orders" :names="names" :earning="earning" :as-of="asOf" />

        <PointsTab v-else-if="tab === 'points'" :points="points" :wallet="wallet" :mobile-app="devices !== null" :as-of="asOf" />

        <ReferralsTab v-else-if="tab === 'referrals' && referrals" :referrals="referrals" :as-of="asOf" :has-app="(devices?.length ?? 0) > 0" />

        <AdjustPointsDialog v-if="can.adjustPoints" v-model:open="adjusting" :member-id="member.id" :balance="points.balance" :reasons="points.adjustReasons" />
        <ChangeTierDialog v-if="canChangeTier" v-model:open="changingTier" :member-id="member.id" :tiers="points.tiers" :current="points.tier" :by-points="points.tierByPoints" />
        <DoNotMarketDialog v-if="can.edit" v-model:open="doNotMarketOpen" :member-id="member.id" :standing="doNotMarket !== null" />
        <ReplaceMobileDialog v-if="can.edit" v-model:open="replacingPhone" :member-id="member.id" :phone="phone" :vouchers="devices !== null" />
        <AnonymiseMemberDialog v-if="can.delete" v-model:open="anonymising" :member-id="member.id" />
    </CdpLayout>
</template>
