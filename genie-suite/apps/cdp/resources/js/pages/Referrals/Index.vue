<script setup lang="ts">
import type { LedgerColumn, LedgerPage, LedgerSort } from '@genie/ui/components/ledger-table';
import { router } from '@inertiajs/vue3';
import { computed } from 'vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import { useShownColumns } from '@/components/list/columns';
import EditColumns from '@/components/list/EditColumns.vue';
import ListBar from '@/components/list/ListBar.vue';
import ListTable from '@/components/list/ListTable.vue';
import ListTabs from '@/components/list/ListTabs.vue';
import RecordLink from '@/components/list/RecordLink.vue';
import EmptyCard from '@/components/page/EmptyCard.vue';
import Panel from '@/components/page/Panel.vue';
import { __, formatDate, formatMoney, formatNumber } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { referralChipClass, referralStateDetail, referralTab, referralTabLabel } from '@/referrals';
import type { ReferralTab } from '@/referrals';
import type { AnalyticsPeriod, ReferralMember, ReferralRowData } from '@/types/cdp';

/**
 * All Referrals (CDP prototype v1.1 `all-referrals.html`, D5): every friend who joined with a code in the chosen dates
 * (LR-23), on the list engine: the Status groups as tabs, a search on either Member, every column sortable, First
 * Order Value highest first at first (LR-24). Nothing on it compares, so the period bar has no Previous Period (W11
 * deviation). A row opens the referrer's profile on its Referrals tab with the friend marked; each name opens that
 * Member. The list is read a page at a time, so its search, sort and page are its URL, with the period's.
 */
type Query = { tab: ReferralTab | null; q: string; sort: string; dir: 'asc' | 'desc'; page: number };

/** The server's default sort, which the URL leaves out. */
const DEFAULT_SORT = { sort: 'firstOrderAmount', dir: 'desc' } as const;

const props = defineProps<{
    tabs: { key: 'all' | ReferralTab; count: number }[];
    list: { rows: ReferralRowData[]; page: LedgerPage };
    query: Query;
    /** The days the friends joined in; null before the Tenant's first POS Order, when the list holds every day. */
    period: AnalyticsPeriod | null;
    firstOrderOn: string | null;
    asOf: string;
    /** Any referral at all, for the empty card. */
    any: boolean;
    rulesSaved: boolean;
}>();

const dash = '—';

function nameOf(member: ReferralMember): string {
    return member.anonymised ? __('Anonymised member') : (member.name ?? member.code);
}

/** A column and the Edit Columns section it is listed under (v1.1 `all-referrals.html`: Referral, then Order). */
type ReferralColumn = LedgerColumn<ReferralRowData> & { section: string };

const columns = computed<ReferralColumn[]>(() => {
    const referral = __('Referral');
    const order = __('Order');

    return [
        { key: 'referrer', label: __('Referrer'), section: referral, sortable: true, value: (row) => nameOf(row.referrer) },
        { key: 'member', label: __('New Member'), section: referral, sortable: true, value: (row) => nameOf(row.member) },
        { key: 'status', label: __('Status'), section: referral, width: 170, sortable: true, value: (row) => referralTabLabel(referralTab(row.state)) },
        { key: 'joined', label: __('Joined'), section: referral, width: 130, sortable: true, sortFirst: 'desc', value: (row) => formatDate(row.joinedOn) },
        { key: 'firstOrderOn', label: __('First Order Date'), section: order, width: 150, sortable: true, sortFirst: 'desc', value: (row) => (row.firstOrderOn ? formatDate(row.firstOrderOn) : dash) },
        {
            key: 'firstOrderAmount',
            label: __('First Order Value'),
            section: order,
            width: 150,
            align: 'end',
            sortable: true,
            sortFirst: 'desc',
            value: (row) => (row.firstOrderAmount === null ? dash : formatMoney(row.firstOrderAmount, 'MYR')),
        },
    ];
});

/** Every column but the Referrer, which the list always shows; all shown at first, as v1.1's. */
const pickable = computed(() => columns.value.filter((column) => column.key !== 'referrer'));
const DEFAULTS = ['member', 'status', 'joined', 'firstOrderOn', 'firstOrderAmount'];
const picked = useShownColumns('cdp.referrals.columns', { known: pickable.value.map((column) => column.key), defaults: DEFAULTS });
const visible = computed(() => ['referrer', ...picked.value]);

const sort = computed<LedgerSort>(() => ({ key: props.query.sort, descending: props.query.dir === 'desc' }));

const filtered = computed(() => props.query.q !== '');

/** The list as the URL asks for it, with some of it changed, in the same period. Any change but the page goes back to page 1. */
function visit(change: Partial<Query>): void {
    const next = { ...props.query, page: 1, ...change };
    const sorted = next.sort !== DEFAULT_SORT.sort || next.dir !== DEFAULT_SORT.dir;

    router.get(
        '/referrals/all',
        {
            ...props.period?.query,
            ...(next.tab ? { tab: next.tab } : {}),
            ...(next.q ? { q: next.q } : {}),
            ...(sorted ? { sort: next.sort, dir: next.dir } : {}),
            ...(next.page > 1 ? { page: next.page } : {}),
        },
        { preserveState: true, preserveScroll: true },
    );
}

const tab = computed(() => props.query.tab ?? 'all');
const tabs = computed(() => props.tabs.map((one) => ({ key: one.key, count: one.count, label: one.key === 'all' ? __('All') : referralTabLabel(one.key) })));

/** The referrer's profile on its Referrals tab, the friend marked. */
function open(row: ReferralRowData): void {
    if (!row.referrer.anonymised) {
        router.visit(`/members/${row.referrer.id}?tab=referrals&friend=${row.id}`);
    }
}
</script>

<template>
    <CdpLayout :title="__('All Referrals')">
        <EmptyCard
            v-if="!any"
            :title="__('No referrals yet')"
            :line="__('Friends who join in the Mobile App with a member\'s code are listed here.')"
            :action="rulesSaved ? null : { label: __('Set Up Referral Rules'), href: '/referrals/rules' }"
            data-test="referrals-empty"
        />

        <PeriodPicker v-if="any && period && firstOrderOn" :period="period" :first-order-on="firstOrderOn" :as-of="asOf" />

        <Panel v-if="any" :title="__('All Referrals')" :description="__('Every friend who joined with a referral code, who referred them, and how far it got.')" panel-class="list-card" data-test="referrals-card">

            <ListTabs :model-value="tab" :tabs="tabs" :label="__('Status')" data-test="referral-tabs" @update:model-value="(key: string) => visit({ tab: key === 'all' ? null : (key as ReferralTab) })" />

            <ListBar :search="query.q" @update:search="(q: string) => visit({ q })" :placeholder="__('Search name, mobile or code')" :count="__('Showing :shown of :total referrals', { shown: formatNumber(list.page.total), total: formatNumber(tabs[0].count) })" :filtered="filtered" @clear="visit({ q: '' })">
                <EditColumns v-model="picked" :columns="pickable" :defaults="DEFAULTS" />
            </ListBar>

            <ListTable
                :columns="columns"
                :visible="visible"
                :rows="list.rows"
                :row-key="(row) => row.id"
                :sort="sort"
                :filters="{}"
                :page="list.page"
                @select="open"
                @sort="(next: LedgerSort) => visit({ sort: next.key, dir: next.descending ? 'desc' : 'asc' })"
                @page="(page: number) => visit({ page })"
            >
                <template #cell-referrer="{ row, value }">
                    <span v-if="row.referrer.anonymised" class="text-(--ink3)">{{ value }}</span>
                    <RecordLink v-else :href="`/members/${row.referrer.id}?tab=referrals&friend=${row.id}`" :name="value" class="font-semibold hover:underline" :data-test="`referrer-${row.id}`">
                        {{ value }}
                    </RecordLink>
                </template>

                <template #cell-member="{ row, value }">
                    <span v-if="row.member.anonymised" class="text-(--ink3)">{{ value }}</span>
                    <RecordLink v-else :href="`/members/${row.member.id}`" :name="value" class="hover:underline" :data-test="`friend-${row.id}`">{{ value }}</RecordLink>
                </template>

                <template #cell-status="{ row, value }">
                    <span class="status-chip" :class="referralChipClass(row.state)" :title="referralStateDetail(row)" :data-test="`status-${row.id}`">{{ value }}</span>
                </template>

                <template #empty>
                    <span data-test="no-referrals">{{ __('No referrals match this search or these filters.') }}</span>
                </template>
            </ListTable>
        </Panel>
    </CdpLayout>
</template>
