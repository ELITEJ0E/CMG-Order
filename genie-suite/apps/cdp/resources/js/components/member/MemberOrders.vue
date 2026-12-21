<script setup lang="ts">
import type { LedgerColumn, LedgerSort } from '@genie/ui/components/ledger-table';
import { printedCell, textCell } from '@genie/ui/lib/page-export';
import { router } from '@inertiajs/vue3';
import ListTable from '@/components/list/ListTable.vue';
import RecordLink from '@/components/list/RecordLink.vue';
import Panel from '@/components/page/Panel.vue';
import { __, formatMoney, formatNumber, formatShortDate } from '@/i18n';
import { salesChannelLabel } from '@/segments';
import { termLabel, termTip } from '@/terms';
import { orderStatusLabel, readSort, writeSort } from '@/transactions';
import type { MemberOrderPage, MemberOrderRow, OrderNames } from '@/types/cdp';

/**
 * A Member's every order (slice 15, D14), ten a page, newest first: a Visit's running total sums to Total Spent at the
 * newest. The profile's Orders tab, and all an anonymised Member's profile shows (HITL 10b). Every column sorts from its
 * header (v1.1 `data-sort="self"`): the server sorts the whole list, back to page one, the sort kept in the URL
 * (`orders_sort`); each order keeps its own running total.
 */
const props = defineProps<{
    orders: MemberOrderPage;
    names: OrderNames;
    /** Their tier and its earn rate now (×1.5), for Points Earned's tip; null when loyalty is off, none on an anonymised profile. */
    earning?: { tier: string; rate: number } | null;
    /** The business day (`Y-m-d`): a date in its year is written without the year. */
    asOf?: string;
}>();

const dash = '—';
const outletName = (id: string | null): string => (id === null ? dash : (props.names.outlets[id] ?? id));
const date = (value: string | null): string => (value === null ? dash : formatShortDate(value, props.asOf));

const orderColumns: LedgerColumn<MemberOrderRow>[] = [
    {
        key: 'order',
        label: __('Order No'),
        width: 170,
        sortable: true,
        value: (row) => row.order,
        // The status chip beside a number, in the sheet too.
        exportCell: (row) => textCell(row.status === 'completed' ? row.order : `${row.order} (${orderStatusLabel(row.status)})`),
    },
    { key: 'date', label: __('Date'), width: 120, sortable: true, sortFirst: 'desc', value: (row) => date(row.date) },
    { key: 'channel', label: __('Order Channel'), width: 130, sortable: true, value: (row) => salesChannelLabel(row.channel) },
    { key: 'outlet', label: __('Outlet'), width: 150, sortable: true, value: (row) => outletName(row.outlet) },
    {
        key: 'net',
        label: __('Amount'),
        width: 110,
        align: 'end',
        sortable: true,
        value: (row) => formatMoney(row.net, row.currency),
        // A voided order shows its total struck through: in the sheet, as text, so a sum of the column leaves it out.
        exportCell: (row) => (row.status === 'voided' ? textCell(__(':money, voided', { money: formatMoney(row.total, row.currency) })) : printedCell(formatMoney(row.net, row.currency))),
    },
    { key: 'points', label: termLabel('pointsEarned'), tip: termTip('pointsEarned', props.earning ?? undefined), width: 120, align: 'end', sortable: true, value: (row) => formatNumber(row.points) },
    {
        key: 'runningTotal',
        label: __('Running Total'),
        width: 130,
        align: 'end',
        sortable: true,
        value: (row) => (row.runningTotal === null ? dash : formatMoney(row.runningTotal, row.currency)),
    },
    { key: 'pointsExpire', label: __('Points Expire'), width: 130, sortable: true, sortFirst: 'desc', value: (row) => date(row.pointsExpire) },
];
const orderColumnKeys = orderColumns.map((column) => column.key);
const orderHref = (row: MemberOrderRow): string => `/transactions/${row.id}?from=member`;

function visit(query: Record<string, string | number>): void {
    router.get(window.location.pathname, { ...Object.fromEntries(new URLSearchParams(window.location.search)), ...query }, { only: ['orders', 'names'], preserveScroll: true, preserveState: true });
}

function ordersPage(next: number): void {
    visit({ orders: next });
}

/** A sort applies to every order, so it starts again at page one. */
function sortOrders(sort: LedgerSort): void {
    visit({ orders_sort: writeSort(sort), orders: 1 });
}

/** The description's order: newest first by default, or the column it is sorted by. */
function sortWords(sort: string): string {
    const { key, descending } = readSort(sort);

    if (key === 'date') {
        return descending ? __('newest first') : __('oldest first');
    }

    const label = orderColumns.find((column) => column.key === key)?.label ?? key;

    return descending ? __('by :column, high to low', { column: label }) : __('by :column, low to high', { column: label });
}
</script>

<template>
    <Panel
        :title="__('Order Transactions')"
        :description="
            orders.total === 0
                ? __('No orders yet')
                : __(':count orders, all time, :order. The running total adds up their orders, net of refunds.', { count: formatNumber(orders.total), order: sortWords(orders.sort) })
        "
        panel-class="list-card"
        data-test="orders"
    >
        <p v-if="orders.total === 0" class="data-tbl-empty" data-test="no-orders">{{ __('No orders yet.') }}</p>
        <ListTable
            v-else
            :columns="orderColumns"
            :visible="orderColumnKeys"
            :rows="orders.rows"
            :row-key="(row) => row.id"
            :row-href="orderHref"
            :sort="readSort(orders.sort)"
            :filters="{}"
            :page="orders"
            @sort="sortOrders"
            @page="ordersPage"
        >
            <template #cell-order="{ row, value }">
                <!-- The order's page, with the way back to this profile (slice 12d, D4). -->
                <RecordLink :href="orderHref(row)" :name="value" class="font-semibold tabular-nums hover:underline" :data-test="`order-link-${row.id}`">{{ value }}</RecordLink>
                <span v-if="row.status !== 'completed'" class="detail-chip ml-1.5" :data-test="`order-status-${row.id}`">{{ orderStatusLabel(row.status) }}</span>
            </template>
            <template #cell-net="{ row, value }">
                <span :class="row.status === 'voided' ? 'text-(--ink3) line-through' : ''" :title="row.refunded > 0 ? __(':money refunded', { money: formatMoney(row.refunded, row.currency) }) : undefined">
                    {{ row.status === 'voided' ? formatMoney(row.total, row.currency) : value }}
                </span>
            </template>
            <template #cell-pointsExpire="{ row, value }">
                <span v-if="row.pointsExpired" class="text-(--ink3)" :title="__('Expired')">{{ value }}</span>
                <template v-else>{{ value }}</template>
            </template>
        </ListTable>
    </Panel>
</template>
