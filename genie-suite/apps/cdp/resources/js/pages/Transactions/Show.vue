<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { IconBuildingStore, IconCalendar, IconChevronLeft, IconChevronRight, IconDeviceMobile, IconReceipt, IconUser } from '@tabler/icons-vue';
import { computed } from 'vue';
import RecordLink from '@/components/list/RecordLink.vue';
import KpiCard from '@/components/page/KpiCard.vue';
import Panel from '@/components/page/Panel.vue';
import RecordHead from '@/components/page/RecordHead.vue';
import SortTh from '@/components/page/SortTh.vue';
import type { SortControl } from '@/components/page/tableSort';
import TipLabel from '@/components/page/TipLabel.vue';
import { __, formatMoney, formatNumber, formatShortDate, formatShortDateTime } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { orderTypeLabel } from '@/members';
import { rememberedLink } from '@/periodScope';
import { isPlainClick, openRecord } from '@/records';
import { salesChannelLabel } from '@/segments';
import { quietBasis, termLabel, termTip } from '@/terms';
import { dayPartLabel, orderStatusLabel, paymentLabel, readSort } from '@/transactions';
import type { OrderNames, OrderRecordProps, OrderStatus } from '@/types/cdp';
import { multiplierText } from '@/vouchers';

/**
 * One POS Order (slice 12d, D10; CDP prototype v1.1 `transaction.html`): the white record header (the order's grey
 * receipt tile, its number and status, then the links row: its date, outlet, channel and Member or Guest), every field
 * the CDP holds, its lines and refunds, how its total was reached and paid, its points and Voucher, and the Member's
 * other orders, each column sorting the whole list from its header. In the slide-in the secondary columns leave.
 */
const props = defineProps<
    OrderRecordProps & {
        tiers: Record<string, string>;
        names: OrderNames;
        back: { href: string; label: 'list' | 'member' };
        can: { viewMembers: boolean };
        /** The Member's name, for the heading line (v1.1): only to those who may see personal data, and when they have one. */
        memberName: string | null;
        /** The business day (`Y-m-d`): a date in its year is written without the year. */
        asOf: string;
    }
>();

const dash = '—';
const order = computed(() => props.order);
const money = (sen: number | null): string => (sen === null ? dash : formatMoney(sen, props.order.currency));
const less = (sen: number): string => `−${money(sen)}`;
const tierName = (code: string | null): string => (code === null ? dash : (props.tiers[code] ?? code));
const outletName = (id: string): string => props.names.outlets[id] ?? id;
const itemName = (id: string): string => props.names.items[id] ?? id;
const categoryName = (id: string | null): string => (id === null ? dash : (props.names.categories[id] ?? id));
/** Every date on the page as the CDP's short date (v1.1), a moment with its time. */
const shortDate = (value: string): string => formatShortDate(value, props.asOf);
const shortDateTime = (value: string): string => formatShortDateTime(value, props.asOf);

const member = computed(() => (props.member && !props.member.anonymised ? props.member : null));
const memberLabel = computed(() => (order.value.memberId === null ? __('Guest') : order.value.memberCode));
// An anonymised Member's profile opens too, with their orders only (HITL 10b).
const memberLinks = computed(() => props.can.viewMembers && props.member !== null);

/** The order's state as a chip: completed in the good colour, voided in the bad, a refund quiet. */
function statusTone(status: OrderStatus): string {
    return status === 'completed' ? 'good' : status === 'voided' ? 'bad' : 'plain';
}

/** Points per RM1 at the order: the base rate times the tier's multiplier, kept in millionths; and the tier, when known. */
const earnRate = computed(() => {
    if (props.points.earnRate === null) {
        return null;
    }

    const rate = formatNumber(props.points.earnRate / 1_000_000);

    return props.points.tier === null ? __(':rate per RM1', { rate }) : __(':rate per RM1 at :tier', { rate, tier: tierName(props.points.tier) });
});

/** All Orders filtered to one value (v1.1 `entityLinks`: an outlet, a channel, the Guest tab), over the tab's period. */
function ordersWhere(column: string, value: string): string {
    return rememberedLink(`/transactions?${new URLSearchParams({ [`filter[${column}]`]: value }).toString()}`);
}

/** The order's tier's earn rate as a multiple per RM 1 (×1.5), for Points Earned's tip. */
const orderRate = computed(() => (props.points.earnRate === null ? undefined : props.points.earnRate / 1_000_000));

/** The order's points have expired from their expiry day on (v1.1 "Points Expired"). */
const pointsExpired = computed(() => props.points.expiresOn !== null && props.points.expiresOn.slice(0, 10) <= props.asOf);

/** Points Earned's tip: the order's tier and its rate, or a Guest's order. */
const pointsTip = computed(() =>
    order.value.memberId === null
        ? termTip('pointsEarned', { guest: true })
        : termTip('pointsEarned', props.points.tier === null || orderRate.value === undefined ? undefined : { tier: tierName(props.points.tier), rate: orderRate.value }),
);

/** Tier's tip on the Member card: its rate, known when their tier now is the one the order was earned at. */
const memberTierTip = computed(() => termTip('tier', member.value && member.value.tier !== null && member.value.tier === props.points.tier ? { rate: orderRate.value } : undefined));

/** Status's tip on the Member card: the stage's rule, then how long they have been quiet against their usual gap. */
const memberStatusTip = computed(() => {
    const m = member.value;

    if (!m || m.stage === null) {
        return termTip('status');
    }

    return termTip('status', { stage: m.stage, basis: m.quietDays === null ? undefined : quietBasis(m.quietDays, m.usualGap) });
});

/** How it was paid, each way once; cash vouchers alone when the till sent no payments. */
const paidBy = computed(() => {
    const methods = [...new Set(props.payments.map((payment) => paymentLabel(payment.method)))];

    return methods.length > 0 ? methods.join(', ') : props.cashVoucherPaid > 0 ? __('Cash vouchers') : dash;
});

/** Order Details (v1.1): the outlet and channel are in the header's links, so the card leaves them out. */
const details = computed<{ key: string; label: string; tip?: string; value: string }[]>(() => [
    { key: 'status', label: termLabel('orderStatus'), tip: termTip('orderStatus'), value: orderStatusLabel(order.value.status) },
    { key: 'paidBy', label: __('Payment Method'), value: paidBy.value },
    { key: 'orderType', label: termLabel('serviceType'), tip: termTip('serviceType'), value: orderTypeLabel(order.value.orderType) },
    { key: 'dayPart', label: termLabel('dayPart'), tip: termTip('dayPart'), value: dayPartLabel(order.value.dayPart) },
    { key: 'completedAt', label: __('Completed At'), value: shortDateTime(order.value.completedAt) },
    ...(order.value.voidedAt ? [{ key: 'voidedAt', label: __('Voided At'), value: shortDateTime(order.value.voidedAt) }] : []),
    { key: 'member', label: __('Member ID'), value: memberLabel.value ?? dash },
    { key: 'tier', label: __('Tier at the Order'), value: tierName(order.value.tier) },
    { key: 'items', label: __('Items'), value: order.value.items === null ? dash : formatNumber(order.value.items) },
    { key: 'offline', label: __('Captured Offline'), value: order.value.capturedOffline ? __('Yes') : __('No') },
    { key: 'currency', label: __('Currency'), value: order.value.currency },
    { key: 'version', label: __('Version'), value: formatNumber(order.value.version) },
]);

/**
 * The Subtotal, plus service charge and SST, less discounts, is what was collected (the Grand Total), in v1.1's order
 * (`transaction.html`). The voucher discount is ours (DV-21).
 */
const steps = computed(() => [
    ...(order.value.serviceCharge ? [{ key: 'service', label: __('Service Charge'), value: `+${money(order.value.serviceCharge)}` }] : []),
    ...(order.value.tax ? [{ key: 'tax', label: __('SST'), value: `+${money(order.value.tax)}` }] : []),
    ...(order.value.promotionDiscount > 0 ? [{ key: 'promotion', label: __('Promotion Discount'), value: less(order.value.promotionDiscount) }] : []),
    ...(order.value.voucherDiscount > 0 ? [{ key: 'voucher', label: __('Voucher Discount'), value: less(order.value.voucherDiscount) }] : []),
]);

/** The Items' Subtotal row (v1.1): the lines' net added up. */
const linesNet = computed(() => props.lines.reduce((sum, line) => sum + line.net, 0));

function entryLabel(kind: string): string {
    const labels: Record<string, string> = {
        earn: __('Earned'),
        redeem: __('Spent'),
        order_change: __('Changed by a refund or void'),
        given_back: __('Given back'),
        expire: __('Expired'),
        adjust: __('Adjusted'),
        profile: __('Profile reward'),
    };

    return labels[kind] ?? kind;
}

/** Another of the Member's orders, opened with the same way back as this one. */
function otherHref(id: number): string {
    return props.back.label === 'member' ? `/transactions/${id}?from=member` : `/transactions/${id}`;
}

/** A row opens its order in the slide-in (v1.1 `openRecord`), as a list's row does; its links keep their own click. */
function openOther(id: number, name: string, event: MouseEvent): void {
    if ((event.target as HTMLElement).closest('a, button') || window.getSelection()?.toString() || !isPlainClick(event)) {
        return;
    }

    openRecord(otherHref(id), { title: name, opener: (event.currentTarget as HTMLElement).querySelector<HTMLElement>('a[href]') });
}

function visitOthers(query: Record<string, string | number>): void {
    router.get(window.location.pathname, { ...Object.fromEntries(new URLSearchParams(window.location.search)), ...query }, { only: ['others'], preserveScroll: true, preserveState: true });
}

function othersPage(next: number): void {
    visitOthers({ others: next });
}

/** The columns that read high to low first: the date, newest first, and the figures. */
const OTHERS_DESC_FIRST = ['date', 'total', 'points'];

/**
 * Other Orders' headers (v1.1 `data-sort="self"`): every column sorts the Member's whole list on the server, back to
 * page one, the sort kept in the URL (`others_sort`). A click flips the column, or starts it the way it reads first.
 */
const othersSort: SortControl = {
    sorted(key) {
        const sort = readSort(props.others?.sort ?? '-date');

        return sort.key === key ? (sort.descending ? 'desc' : 'asc') : null;
    },
    flip(key) {
        const now = this.sorted(key);
        const descending = now === null ? OTHERS_DESC_FIRST.includes(key) : now === 'asc';

        visitOthers({ others_sort: `${descending ? '-' : ''}${key}`, others: 1 });
    },
};
</script>

<template>
    <CdpLayout :title="__('Order')" :back-href="back.href" :trail="{ list: __('All Orders'), href: '/transactions', kind: __('Order'), tile: 'grey', icon: IconReceipt, name: order.order }">
        <RecordHead :name="order.order" kind="grey" :icon="IconReceipt" name-test="order-no">
            <template #chips>
                <span :class="`status-chip status-chip--${statusTone(order.status)}`" data-test="order-status">{{ orderStatusLabel(order.status) }}</span>
            </template>
            <template #links>
                <span :title="`${termLabel('dayPart')}: ${dayPartLabel(order.dayPart)}`" :data-label="__('Date')" data-test="order-date-link">
                    <IconCalendar aria-hidden="true" /><span>{{ shortDate(order.completedAt) }}</span>
                </span>
                <Link :href="ordersWhere('outlet', order.outlet)" :title="__('Filter All Orders by this outlet')" :data-label="__('Outlet')" data-test="order-outlet-link">
                    <IconBuildingStore aria-hidden="true" /><span>{{ outletName(order.outlet) }}</span>
                </Link>
                <Link :href="ordersWhere('channel', order.channel)" :title="__('Filter All Orders by this channel')" :data-label="__('Channel')" data-test="order-channel-link">
                    <IconDeviceMobile aria-hidden="true" /><span>{{ salesChannelLabel(order.channel) }}</span>
                </Link>
                <template v-if="order.memberId !== null">
                    <RecordLink
                        v-if="memberLinks"
                        :href="`/members/${order.memberId}`"
                        :name="memberName ?? memberLabel ?? undefined"
                        class="k-mem"
                        :title="__('Open member: :code', { code: memberLabel ?? '' })"
                        :data-label="__('Member')"
                        data-test="member-link"
                    >
                        <IconUser aria-hidden="true" /><span>{{ memberName ?? memberLabel }}</span>
                    </RecordLink>
                    <span v-else class="k-mem" :title="__('Member')" :data-label="__('Member')" data-test="member-link"><IconUser aria-hidden="true" /><span>{{ memberLabel }}</span></span>
                </template>
                <Link v-else :href="ordersWhere('member', 'walk_in')" class="k-mem" :title="__('Filter All Orders to guest orders')" :data-label="__('Customer')" data-test="order-guest-link">
                    <IconUser aria-hidden="true" /><span>{{ __('Guest order') }}</span>
                </Link>
            </template>
        </RecordHead>

        <div class="@container">
            <div class="kpi-grid kpi-grid--pair" data-test="kpis">
                <KpiCard
                    :label="termLabel('grandTotal')"
                    :tooltip="termTip('grandTotal')"
                    :value="money(order.total)"
                    :sub="order.refunded > 0 ? __(':money refunded', { money: money(order.refunded) }) : __('on this order')"
                    data-test="kpi-total"
                />
                <KpiCard
                    :label="termLabel('pointsEarned')"
                    :tooltip="pointsTip"
                    :value="formatNumber(points.earned)"
                    :sub="earnRate ?? (order.memberId === null ? __('Guest orders earn nothing') : __('on this order'))"
                    data-test="kpi-points"
                />
            </div>
        </div>

        <Panel :title="__('Order Details')" :description="__('Where and how the order was placed and paid')">
            <div class="@container">
                <dl class="detail-facts detail-facts--4" data-test="details">
                    <div v-for="field in details" :key="field.key">
                        <dt>
                            <TipLabel v-if="field.tip" :tip="field.tip">{{ field.label }}</TipLabel>
                            <template v-else>{{ field.label }}</template>
                        </dt>
                        <dd :class="{ 'break-all': field.key === 'member' }">{{ field.value }}</dd>
                    </div>
                </dl>
            </div>
        </Panel>

        <Panel :title="__('Items')" :description="lines.length === 0 ? undefined : __('Each line as the till sent it, and what refunds took off it')" panel-class="list-card">
            <p v-if="lines.length === 0" class="data-tbl-empty" data-test="no-lines">{{ __('This order was recorded before the CDP kept its lines.') }}</p>
            <div v-else class="data-tbl-wrap">
                <table class="data-tbl data-tbl--card" data-test="lines">
                    <thead>
                        <tr>
                            <th>{{ __('Item') }}</th>
                            <th class="embed-hide">{{ __('Category') }}</th>
                            <th class="embed-hide">{{ __('Combo') }}</th>
                            <th class="r">{{ __('Qty') }}</th>
                            <th class="r embed-hide">{{ __('Unit Price') }}</th>
                            <th class="r embed-hide">{{ __('Promotion') }}</th>
                            <th class="r embed-hide">{{ __('Voucher') }}</th>
                            <th class="r">{{ __('Net') }}</th>
                            <th class="r">{{ __('Refunded') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="line in lines" :key="line.position" :data-test="`line-${line.position}`">
                            <td><b>{{ itemName(line.item_id) }}</b></td>
                            <td class="text-(--ink3) embed-hide">{{ categoryName(line.category_id) }}</td>
                            <td class="text-(--ink3) embed-hide">{{ line.combo_id ?? dash }}</td>
                            <td class="r">{{ formatNumber(line.qty) }}</td>
                            <td class="r embed-hide">{{ money(line.unit_price) }}</td>
                            <td class="r embed-hide">{{ line.promotion_discount ? less(line.promotion_discount) : dash }}</td>
                            <td class="r embed-hide">{{ line.voucher_discount ? less(line.voucher_discount) : dash }}</td>
                            <td class="r">{{ money(line.net) }}</td>
                            <td class="r">
                                <template v-if="line.refunded > 0 || line.refundedQty > 0">
                                    {{ money(line.refunded) }}
                                    <span class="text-(--ink3)">({{ __(':qty of :all', { qty: formatNumber(line.refundedQty), all: formatNumber(line.qty) }) }})</span>
                                </template>
                                <template v-else>{{ dash }}</template>
                            </td>
                        </tr>
                        <tr data-test="lines-subtotal">
                            <td><b>{{ __('Subtotal') }}</b></td>
                            <td class="embed-hide" />
                            <td class="embed-hide" />
                            <td />
                            <td class="embed-hide" />
                            <td class="embed-hide" />
                            <td class="embed-hide" />
                            <td class="r"><b>{{ money(linesNet) }}</b></td>
                            <td />
                        </tr>
                    </tbody>
                </table>
            </div>

            <ul v-if="refunds.length > 0" class="chart-note flex flex-col gap-1" data-test="refunds">
                <li v-for="refund in refunds" :key="refund.id">
                    {{ __('Refunded :money on :time', { money: money(refund.counted), time: shortDateTime(refund.refundedAt) }) }}
                    <span v-if="refund.counted !== refund.refundTotal">· {{ __('the till sent :total in all', { total: money(refund.refundTotal) }) }}</span>
                </li>
            </ul>
        </Panel>

        <div class="@container">
            <!-- v1.1: a Guest's order has no Points card, and the breakdown takes the row. -->
            <div :class="order.memberId === null ? 'flex flex-col' : 'panel-pair items-start'">
                <Panel :title="__('Payment Breakdown')" :description="__('How the grand total was arrived at')">
                    <dl class="sum-rows" data-test="breakdown">
                        <div>
                            <dt>{{ __('Subtotal') }}</dt>
                            <dd>{{ money(order.gross) }}</dd>
                        </div>
                        <div v-for="step in steps" :key="step.key" class="sum-row--sub">
                            <dt>{{ step.label }}</dt>
                            <dd>{{ step.value }}</dd>
                        </div>
                        <div class="sum-row--total">
                            <dt>{{ __('Grand Total') }}</dt>
                            <dd data-test="collected">{{ money(order.total) }}</dd>
                        </div>
                        <div v-for="payment in payments" :key="payment.position" data-test="payment">
                            <dt>
                                {{ __('Paid by :method', { method: paymentLabel(payment.method) }) }}
                                <span v-if="payment.provider" class="text-(--ink3)">· {{ payment.provider }}</span>
                            </dt>
                            <dd>{{ money(payment.amount) }}</dd>
                        </div>
                        <div v-if="payments.length === 0 && cashVoucherPaid > 0" data-test="payment">
                            <dt>{{ __('Paid by Cash Vouchers') }}</dt>
                            <dd>{{ money(cashVoucherPaid) }}</dd>
                        </div>
                        <template v-if="order.refunded > 0">
                            <div>
                                <dt>{{ __('Refunded') }}</dt>
                                <dd>{{ less(order.refunded) }}</dd>
                            </div>
                            <div class="sum-row--total">
                                <dt>{{ __('Net') }}</dt>
                                <dd data-test="net">{{ money(order.net) }}</dd>
                            </div>
                        </template>
                    </dl>
                    <p v-if="order.voidedAt" class="chart-note">{{ __('The order was voided, so it counts for nothing.') }}</p>
                    <p v-else-if="cashVoucherPaid > 0" class="chart-note">{{ __('Cash vouchers pay after tax, like cash; they are not a discount.') }}</p>
                </Panel>

                <Panel v-if="order.memberId !== null" :title="__('Points')" :description="__('What this order earned and spent')">
                    <dl class="sum-rows" data-test="points">
                        <div>
                            <dt>{{ __('Grand Total') }}</dt>
                            <dd>{{ money(order.total) }}</dd>
                        </div>
                        <div v-if="orderRate !== undefined" class="sum-row--sub" data-test="points-earn-rate">
                            <dt>{{ points.tier === null ? __('Earn Rate') : __(':tier Earn Rate', { tier: tierName(points.tier) }) }}</dt>
                            <dd>×{{ formatNumber(orderRate) }}</dd>
                        </div>
                        <div class="sum-row--total">
                            <dt>{{ __('Points Earned') }}</dt>
                            <dd>{{ formatNumber(points.earned) }}</dd>
                        </div>
                        <div>
                            <dt>{{ __('Points Spent on the Order') }}</dt>
                            <dd>{{ formatNumber(points.spent) }}</dd>
                        </div>
                        <div v-for="(spend, index) in points.spends" :key="index" class="sum-row--sub">
                            <dt>{{ spend.late ? __('Points-to-cash, confirmed late') : __('Points-to-cash') }}</dt>
                            <dd>{{ __(':points points for :money off', { points: formatNumber(spend.points), money: money(spend.discount) }) }}</dd>
                        </div>
                        <div data-test="points-expiry">
                            <dt>{{ pointsExpired ? __('Points Expired') : __('Points Expire') }}</dt>
                            <dd>{{ points.expiresOn ? shortDate(points.expiresOn) : dash }}</dd>
                        </div>
                    </dl>
                    <dl v-if="points.entries.length > 0" class="sum-rows mt-3" data-test="point-entries">
                        <div v-for="entry in points.entries" :key="entry.id" class="sum-row--sub">
                            <dt>{{ shortDateTime(entry.recordedAt) }} · {{ entryLabel(entry.kind) }}</dt>
                            <dd>{{ entry.points > 0 ? '+' : '' }}{{ formatNumber(entry.points) }}</dd>
                        </div>
                    </dl>
                </Panel>
            </div>
        </div>

        <Panel v-if="vouchers.used.length > 0" :title="__('Voucher')" :tooltip="__('The order counts towards the outreach that went out last of those that issued its Vouchers.')">
            <dl class="sum-rows" data-test="vouchers">
                <div v-for="copy in vouchers.used" :key="copy.id">
                    <dt class="min-w-0">
                        <span class="flex flex-wrap items-center gap-2">
                            {{ copy.voucher ?? __('A Voucher') }}
                            <span v-if="copy.kind === 'cash'" class="detail-chip">{{ __('Cash voucher') }}</span>
                            <span v-else-if="copy.kind === 'bonus_points'" class="detail-chip">{{ __('Bonus points') }}</span>
                            <span v-if="copy.returned" class="detail-chip">{{ __('Given back') }}</span>
                        </span>
                        <span class="block text-(length:--fs-sm) text-(--ink3)">
                            <template v-if="copy.outreach">
                                {{ copy.outreach.kind === 'campaign' ? __('From the Campaign') : __('From the Automation') }}
                                <Link :href="copy.outreach.href" class="font-semibold text-(--bar) hover:underline">{{ copy.outreach.name }}</Link>
                                · {{ __('went out :time', { time: shortDateTime(copy.outreach.wentOutAt) }) }}
                            </template>
                            <template v-else-if="copy.sourceName">{{ __('Issued by :source', { source: copy.sourceName }) }}</template>
                        </span>
                    </dt>
                    <dd>
                        {{
                            copy.kind === 'cash'
                                ? __(':money paid', { money: money(copy.discount) })
                                : copy.kind === 'bonus_points'
                                  ? __(':times points, in Points earned', { times: multiplierText(copy.pointsMultiplier ?? 100) })
                                  : less(copy.discount)
                        }}
                    </dd>
                </div>
            </dl>
            <p class="chart-note" data-test="credited">
                <template v-if="vouchers.credited">
                    {{ __('Credited to') }}
                    <Link :href="vouchers.credited.href" class="font-semibold text-(--bar) hover:underline">{{ vouchers.credited.name }}</Link>
                </template>
                <template v-else-if="order.voidedAt">{{ __('Credited to nothing: the order was voided.') }}</template>
                <template v-else>{{ __('Credited to no Campaign or Automation.') }}</template>
            </p>
        </Panel>

        <Panel
            v-if="member"
            :title="__('Member')"
            :description="member.stageAsOf ? __('All time; the Lifecycle Stage as of :date', { date: shortDate(member.stageAsOf) }) : __('All time')"
        >
            <div class="@container">
                <dl class="detail-facts detail-facts--4" data-test="member">
                    <div>
                        <dt><TipLabel :tip="memberTierTip">{{ termLabel('tier') }}</TipLabel></dt>
                        <dd>{{ tierName(member.tier) }}</dd>
                    </div>
                    <div>
                        <dt><TipLabel :tip="memberStatusTip">{{ termLabel('status') }}</TipLabel></dt>
                        <dd>{{ member.stageLabel ?? dash }}</dd>
                    </div>
                    <div>
                        <dt><TipLabel :tip="termTip('orders')">{{ termLabel('orders') }}</TipLabel></dt>
                        <dd>{{ formatNumber(member.orders) }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('This Order') }}</dt>
                        <dd>{{ member.position === null ? dash : __('Order :n of :all', { n: formatNumber(member.position), all: formatNumber(member.orders) }) }}</dd>
                    </div>
                    <div>
                        <dt><TipLabel :tip="termTip('sales')">{{ termLabel('sales') }}</TipLabel></dt>
                        <dd>{{ money(member.spent) }}</dd>
                    </div>
                    <div>
                        <dt><TipLabel :tip="termTip('aov')">{{ termLabel('aov') }}</TipLabel></dt>
                        <dd>{{ money(member.average) }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('First Order') }}</dt>
                        <dd>{{ member.firstOrderAt ? shortDate(member.firstOrderAt) : dash }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('Last Order') }}</dt>
                        <dd>{{ member.lastOrderAt ? shortDate(member.lastOrderAt) : dash }}</dd>
                    </div>
                </dl>
            </div>
        </Panel>

        <Panel v-if="others" :title="__('Other Orders from This Member')" :description="others.sort === '-date' ? __('Newest first') : __('Sorted from a column header')" panel-class="list-card">
            <p v-if="others.total === 0" class="data-tbl-empty">{{ __('This is the Member\'s only order.') }}</p>
            <template v-else>
                <div class="data-tbl-wrap">
                    <table class="data-tbl data-tbl--card" data-test="others">
                        <thead>
                            <tr>
                                <SortTh :sort="othersSort" column="order">{{ __('Order No') }}</SortTh>
                                <SortTh :sort="othersSort" column="date">{{ __('Date') }}</SortTh>
                                <SortTh :sort="othersSort" column="outlet" class="embed-hide">{{ __('Outlet') }}</SortTh>
                                <SortTh :sort="othersSort" column="channel" class="embed-hide">{{ __('Order Channel') }}</SortTh>
                                <SortTh :sort="othersSort" column="orderType" class="embed-hide">{{ termLabel('serviceType') }}</SortTh>
                                <SortTh :sort="othersSort" column="total" class="r">{{ termLabel('grandTotal') }}</SortTh>
                                <SortTh :sort="othersSort" column="points" class="r embed-hide">{{ termLabel('pointsEarned') }}</SortTh>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="other in others.rows" :key="other.id" class="data-tbl-opens" :data-test="`other-${other.id}`" @click="openOther(other.id, other.order, $event)">
                                <td>
                                    <RecordLink :href="otherHref(other.id)" :name="other.order" class="font-semibold tabular-nums hover:underline">{{ other.order }}</RecordLink>
                                    <span v-if="other.status !== 'completed'" class="detail-chip ml-1.5" :data-test="`other-status-${other.id}`">{{ orderStatusLabel(other.status) }}</span>
                                </td>
                                <td>{{ shortDate(other.date) }}</td>
                                <td class="embed-hide">{{ outletName(other.outlet) }}</td>
                                <td class="embed-hide">{{ salesChannelLabel(other.channel) }}</td>
                                <td class="embed-hide">{{ orderTypeLabel(other.orderType) }}</td>
                                <td class="r">{{ formatMoney(other.total, other.currency) }}</td>
                                <td class="r embed-hide">{{ formatNumber(other.points) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="list-pager" data-test="others-pager">
                    <span>{{ __(':from–:to of :total', { from: formatNumber(others.from), to: formatNumber(others.to), total: formatNumber(others.total) }) }}</span>
                    <span v-if="others.lastPage > 1" class="list-pager-btns">
                        <button type="button" :disabled="others.page <= 1" :aria-label="__('Previous page')" @click="othersPage(others.page - 1)"><IconChevronLeft aria-hidden="true" /></button>
                        <button type="button" :disabled="others.page >= others.lastPage" :aria-label="__('Next page')" data-test="others-next" @click="othersPage(others.page + 1)">
                            <IconChevronRight aria-hidden="true" />
                        </button>
                    </span>
                </div>
            </template>
        </Panel>

        <p v-if="props.member?.anonymised" class="chart-note" data-test="anonymised-member">
            {{ __('The Member who placed this order was anonymised at their request: only their Member ID is kept, so their details are not shown.') }}
        </p>
    </CdpLayout>
</template>
