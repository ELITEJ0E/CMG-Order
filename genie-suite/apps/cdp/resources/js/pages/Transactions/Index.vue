<script setup lang="ts">
import type { LedgerColumn, LedgerFilterValue, LedgerOption, LedgerSort } from '@genie/ui/components/ledger-table';
import { router, usePage } from '@inertiajs/vue3';
import { IconDownload } from '@tabler/icons-vue';
import { computed } from 'vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import { useShownColumns } from '@/components/list/columns';
import EditColumns from '@/components/list/EditColumns.vue';
import ListBar from '@/components/list/ListBar.vue';
import ListTable from '@/components/list/ListTable.vue';
import ListTabs from '@/components/list/ListTabs.vue';
import type { ListTab } from '@/components/list/ListTabs.vue';
import RecordLink from '@/components/list/RecordLink.vue';
import EmptyCard from '@/components/page/EmptyCard.vue';
import Panel from '@/components/page/Panel.vue';
import TagChip from '@/components/page/TagChip.vue';
import TierChip from '@/components/page/TierChip.vue';
import { __, formatMoney, formatNumber, formatShortDate } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { orderTypeLabel } from '@/members';
import { searchWithoutPreview } from '@/records';
import { salesChannelLabel } from '@/segments';
import { dayPartLabel, ORDER_FILTERS, orderStatusLabel, PAYMENT_METHODS, paymentLabel, readFilters, readSort, writeFilter, writeSort } from '@/transactions';
import type { AnalyticsPeriod, OrderChoices, OrderListQuery, OrderNames, OrderPage, OrderPaymentMethod, OrderRow, OrderStatus, OrderTabs } from '@/types/cdp';

/**
 * All Orders (slice 12d; CDP hi-fi v1.0 `transactions.html`): every POS Order the CDP recorded in the period, live,
 * in one card: tabs over the list, a search, the table and its pager, each filtered, sorted and paged in the database.
 * Filters, search, sort and page are the URL, so a link or the way back from an order keeps them.
 */
const props = defineProps<{
    period: AnalyticsPeriod | null;
    firstOrderOn: string | null;
    asOf: string;
    tabs: OrderTabs | null;
    list: OrderPage | null;
    choices: OrderChoices | null;
    query: OrderListQuery;
    defaultColumns: string[];
    perPageOptions: number[];
    /** Tier names by code. */
    tiers: Record<string, string>;
    names: OrderNames;
    can: { viewMembers: boolean };
}>();

const page = usePage();
const DAY_PARTS = ['breakfast', 'lunch', 'tea', 'dinner', 'supper'];
const STATUSES: OrderStatus[] = ['completed', 'partly_refunded', 'refunded', 'voided'];

const dash = '—';
const money = (sen: number | null, currency = 'MYR'): string => (sen === null ? dash : formatMoney(sen, currency));
const count = (value: number | null): string => (value === null ? dash : formatNumber(value));
/** A day as the prototype's list writes it: no year when it falls in the data's own year. */
const day = (date: string | null): string => (date === null ? dash : formatShortDate(date, props.asOf));
const options = (values: string[], label: (value: string) => string): LedgerOption[] => values.map((value) => ({ value, label: label(value) }));
const outletName = (id: string): string => props.names.outlets[id] ?? id;
const tierName = (code: string | null): string => (code === null ? dash : (props.tiers[code] ?? code));

/** A column, with the Edit Columns section it is listed under (the prototype's groups). */
type OrderColumn = LedgerColumn<OrderRow> & { section: string };

const columns = computed<OrderColumn[]>(() => {
    const choices = props.choices ?? { outlet: [], channel: [], orderType: [], tier: [] };
    const order = __('Order');
    const outlet = __('Outlet');
    const member = __('Member');
    const amounts = __('Amounts');
    const points = __('Points');
    const moneyColumn = (key: keyof OrderRow & string, label: string, value: (row: OrderRow) => number | null, width = 130): OrderColumn => ({
        key, label, section: amounts, width, align: 'end', sortable: true, sortFirst: 'desc', filter: { kind: 'range', prefix: 'RM', decimals: true }, value: (row) => money(value(row), row.currency),
    });
    const countColumn = (key: string, label: string, section: string, value: (row: OrderRow) => number | null, width = 110): OrderColumn => ({
        key, label, section, width, align: 'end', sortable: true, sortFirst: 'desc', filter: { kind: 'range' }, value: (row) => count(value(row)),
    });
    const oneOf = (key: string, label: string, section: string, choices: LedgerOption[], value: (row: OrderRow) => string, width = 140): OrderColumn => ({
        key, label, section, width, sortable: true, filter: { kind: 'oneOf', options: choices }, value,
    });

    return [
        { key: 'order', label: __('Order No'), section: '', width: 160, sortable: true, filter: { kind: 'contains', placeholder: __('e.g. HH1-0042') }, value: (row) => row.order },
        { key: 'date', label: __('Date'), section: order, width: 120, sortable: true, sortFirst: 'desc', filter: { kind: 'dates' }, value: (row) => day(row.date) },
        { key: 'time', label: __('Time'), section: order, width: 90, sortable: true, sortFirst: 'desc', value: (row) => row.time },
        oneOf('dayPart', __('Day Part'), order, options(DAY_PARTS, dayPartLabel), (row) => dayPartLabel(row.dayPart), 120),
        oneOf('outlet', __('Outlet'), outlet, options(choices.outlet, outletName), (row) => outletName(row.outlet), 170),
        oneOf('channel', __('Order Channel'), order, options(choices.channel, salesChannelLabel), (row) => salesChannelLabel(row.channel), 150),
        oneOf('orderType', __('Service'), order, options(choices.orderType, orderTypeLabel), (row) => orderTypeLabel(row.orderType), 130),
        oneOf('status', __('Status'), order, options(STATUSES, (status) => orderStatusLabel(status as OrderStatus)), (row) => orderStatusLabel(row.status), 140),
        oneOf('capturedOffline', __('Captured Offline'), order, [{ value: 'yes', label: __('Yes') }, { value: 'no', label: __('No') }], (row) => (row.capturedOffline ? __('Yes') : __('No')), 150),
        // How it was paid (v1.1 Payment, off by default): each method once; the filter finds an order paid any way picked.
        oneOf('payment', __('Payment'), order, options(PAYMENT_METHODS, (method) => paymentLabel(method as OrderPaymentMethod)), (row) => (row.payments.length === 0 ? dash : row.payments.map(paymentLabel).join(', ')), 150),
        {
            key: 'member',
            label: __('Member ID'),
            section: member,
            width: 170,
            sortable: true,
            filter: { kind: 'oneOf', options: [{ value: 'member', label: __('Member') }, { value: 'walk_in', label: __('Guest') }], contains: { label: __('Member ID contains'), placeholder: __('e.g. CUS-0001') } },
            value: (row) => (row.memberId === null ? __('Guest') : (row.memberCode ?? '')),
        },
        // A Member's order or a Guest's (v1.1 Customer, off by default), a chip: its filter is Member ID's, the tabs'.
        {
            key: 'customer',
            label: __('Customer'),
            section: member,
            width: 120,
            sortable: true,
            filter: { kind: 'oneOf', options: [{ value: 'member', label: __('Member') }, { value: 'walk_in', label: __('Guest') }] },
            value: (row) => (row.memberId === null ? __('Guest') : __('Member')),
        },
        oneOf('tier', __('Tier'), member, [...options(choices.tier, tierName), { value: 'none', label: __('No tier') }], (row) => tierName(row.tier), 110),
        countColumn('items', __('Items'), order, (row) => row.items, 90),
        moneyColumn('gross', __('Subtotal'), (row) => row.gross),
        moneyColumn('promotionDiscount', __('Promotion Discount'), (row) => row.promotionDiscount, 180),
        moneyColumn('voucherDiscount', __('Voucher Discount'), (row) => row.voucherDiscount, 160),
        moneyColumn('serviceCharge', __('Service Charge'), (row) => row.serviceCharge, 150),
        moneyColumn('tax', __('Tax'), (row) => row.tax, 110),
        moneyColumn('total', __('Grand Total'), (row) => row.total, 140),
        moneyColumn('refunded', __('Refunded'), (row) => row.refunded),
        moneyColumn('net', __('Net Total'), (row) => row.net, 140),
        countColumn('points', __('Points'), points, (row) => row.points, 100),
        countColumn('pointsSpent', __('Points Spent'), points, (row) => row.pointsSpent, 130),
        { key: 'pointsExpire', label: __('Points Expire'), section: points, width: 140, sortable: true, filter: { kind: 'dates' }, value: (row) => day(row.pointsExpire) },
    ];
});

/** Order No is always shown (the prototype's): Edit Columns lists the others. */
const pickable = computed(() => columns.value.filter((column) => column.key !== 'order'));
const pickableDefaults = computed(() => props.defaultColumns.filter((key) => key !== 'order'));

/**
 * The columns shown, kept per browser (D8), under the hi-fi's own key: a choice made among the midfi's columns starts
 * again from the defaults.
 */
const picked = useShownColumns('cdp.transactions.columns.hifi', { known: pickable.value.map((column) => column.key), defaults: pickableDefaults.value });
const visible = computed(() => ['order', ...picked.value]);

/** Customer's filter is Member ID's Member or Guest part, so its menu shows what the tabs and Member ID's show. */
const filters = computed(() => {
    const read = readFilters(ORDER_FILTERS, props.query.filter);

    return read.member?.oneOf ? { ...read, customer: { oneOf: read.member.oneOf } } : read;
});
const sort = computed(() => readSort(props.query.sort));
const filtered = computed(() => Object.keys(props.query.filter ?? {}).length > 0 || Boolean(props.query.q));

/** The list as the URL asks for it, with one thing changed. Any change but the page goes back to page 1. */
function visit(change: { filter?: Record<string, string>; sort?: string; q?: string; page?: number }): void {
    const filter = change.filter ?? props.query.filter ?? {};
    const q = change.q ?? props.query.q ?? '';

    router.get(
        '/transactions',
        {
            ...props.period?.query,
            ...(q ? { q } : {}),
            ...(Object.keys(filter).length > 0 ? { filter } : {}),
            sort: change.sort ?? props.query.sort,
            per: props.query.per,
            page: change.page ?? 1,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function filterBy(key: string, value: LedgerFilterValue | null): void {
    // Customer sets Member ID's Member or Guest part, keeping any part of an ID it filters by.
    if (key === 'customer') {
        const contains = filters.value.member?.contains;
        const member = { ...(value?.oneOf?.length ? { oneOf: value.oneOf } : {}), ...(contains ? { contains } : {}) };

        filterBy('member', Object.keys(member).length > 0 ? member : null);

        return;
    }

    const filter = { ...(props.query.filter ?? {}) };

    if (value === null) {
        delete filter[key];
    } else {
        filter[key] = writeFilter(ORDER_FILTERS, key, value);
    }

    visit({ filter });
}

/**
 * The tabs (the prototype's All, Member and Guest, HITL 1): each a filter on Member ID, so its
 * column menu shows it and a link keeps it. A tab keeps the other columns' filters and the search.
 */
type OrderTab = ListTab & { member: string | null };

const orderTabs = computed((): OrderTab[] => [
    { key: 'all', label: __('All'), count: props.tabs?.all ?? 0, member: null },
    { key: 'member', label: __('Member'), count: props.tabs?.member ?? 0, member: 'member' },
    { key: 'walk_in', label: __('Guest'), count: props.tabs?.walkIn ?? 0, member: 'walk_in' },
]);

const tab = computed(() => {
    const member = props.query.filter?.member ?? null;

    // A Member ID filter no tab sets (part of an ID, say): no tab is chosen.
    return orderTabs.value.find((one) => one.member === member)?.key ?? '';
});

function pickTab(key: string): void {
    const chosen = orderTabs.value.find((one) => one.key === key);

    if (!chosen) {
        return;
    }

    const filter = Object.fromEntries(Object.entries(props.query.filter ?? {}).filter(([column]) => column !== 'member'));

    visit({ filter: chosen.member === null ? filter : { ...filter, member: chosen.member } });
}

/** The export is the list as filtered, searched and sorted, every row and every column (D9). */
const exportHref = computed(() => {
    const params = new URLSearchParams();

    // The period whole (`period`, `compare`, `align`), as the page's URL has it.
    Object.entries(props.period?.query ?? {}).forEach(([name, value]) => params.set(name, value));

    for (const [key, value] of Object.entries(props.query.filter ?? {})) {
        params.set(`filter[${key}]`, value);
    }

    if (props.query.q) {
        params.set('q', props.query.q);
    }

    params.set('sort', props.query.sort);

    return `/transactions/export?${params.toString()}`;
});

/** An order's page, with the way back to this list as it is now (D4). */
function orderHref(row: OrderRow): string {
    const search = searchWithoutPreview(page.url);

    return search ? `/transactions/${row.id}?back=${encodeURIComponent(search)}` : `/transactions/${row.id}`;
}
</script>

<template>
    <CdpLayout :title="__('All Orders')">
        <EmptyCard
            v-if="!period || !firstOrderOn || !list || !tabs"
            :title="__('No orders yet')"
            :line="__('Orders appear here once they come in from Genie POS or the mini program.')"
            data-test="transactions-empty"
        />

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" />

            <Panel :title="__('All Orders')" :description="__('Every order in the period, including guest orders with no member attached.')" panel-class="list-card" data-test="orders-card">

                <ListTabs :model-value="tab" :tabs="orderTabs" :label="__('Order views')" data-test="order-tabs" @update:model-value="pickTab" />

                <ListBar :search="query.q ?? ''" @update:search="(q: string) => visit({ q })" :placeholder="__('Search order number, member or outlet')" :count="__('Showing :shown of :total orders', { shown: formatNumber(list.total), total: formatNumber(tabs.total) })" :filtered="filtered" @clear="visit({ filter: {}, q: '' })">
                    <a :href="exportHref" download class="wt-btn" data-test="export"><IconDownload aria-hidden="true" />{{ __('Export') }}</a>
                    <EditColumns v-model="picked" :columns="pickable" :defaults="pickableDefaults" />
                </ListBar>

                <ListTable
                    :columns="columns"
                    :visible="visible"
                    :rows="list.rows"
                    :row-key="(row) => row.id"
                    :row-href="orderHref"
                    :row-title="(row) => row.order"
                    :sort="sort"
                    :filters="filters"
                    :page="list"
                    @sort="(next: LedgerSort) => visit({ sort: writeSort(next) })"
                    @filter="filterBy"
                    @page="(next: number) => visit({ page: next })"
                >
                    <template #cell-order="{ row, value }">
                        <RecordLink :href="orderHref(row)" :name="row.order" :data-test="`order-${row.id}`">{{ value }}</RecordLink>
                    </template>

                    <template #cell-channel="{ value }">
                        <TagChip>{{ value }}</TagChip>
                    </template>

                    <template #cell-tier="{ row, value }">
                        <TierChip v-if="row.tier" :code="row.tier" :tiers="tiers" />
                        <template v-else>{{ value }}</template>
                    </template>

                    <template #cell-member="{ row, value }">
                        <span :class="{ 'list-none': row.memberId === null }">{{ value }}</span>
                    </template>

                    <template #cell-customer="{ row, value }">
                        <TagChip :tone="row.memberId === null ? undefined : 'brand'">{{ value }}</TagChip>
                    </template>

                    <template #cell-status="{ row, value }">
                        <span :class="{ 'list-none': row.status !== 'completed' }">{{ value }}</span>
                    </template>

                    <template #empty>
                        <span data-test="no-orders">{{ filtered ? __('No orders match this search or these filters.') : __('No orders in this period.') }}</span>
                    </template>
                </ListTable>
            </Panel>
        </template>
    </CdpLayout>
</template>
