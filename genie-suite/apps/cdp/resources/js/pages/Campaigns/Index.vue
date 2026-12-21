<script setup lang="ts">
import type { LedgerColumn, LedgerFilters, LedgerFilterValue, LedgerSort } from '@genie/ui/components/ledger-table';
import { Link, router } from '@inertiajs/vue3';
import { IconBrandInstagram, IconPlus, IconSpeakerphone } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import { goalOf } from '@/campaignBuilder';
import type { GoalKey } from '@/campaignBuilder';
import type { CampaignStatus } from '@/campaignPage';
import { campaignStatusLabel, campaignStatusTone, campaignTypeLabel, roiText } from '@/campaignPage';
import { storedColumns, useShownColumns } from '@/components/list/columns';
import EditColumns from '@/components/list/EditColumns.vue';
import ListBar from '@/components/list/ListBar.vue';
import ListTable from '@/components/list/ListTable.vue';
import ListTabs from '@/components/list/ListTabs.vue';
import type { ListTab } from '@/components/list/ListTabs.vue';
import RecordLink from '@/components/list/RecordLink.vue';
import EmptyCard from '@/components/page/EmptyCard.vue';
import Panel from '@/components/page/Panel.vue';
import { __, formatDate, formatMoneyWhole, formatNumber, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { sendChannelLabel } from '@/messaging';
import type { SendChannel } from '@/messaging';

/**
 * All Campaigns (CDP prototype v1.1 `campaigns.html`; K7): every Campaign, drafts included, in one list card. Tabs by
 * status, a search, filters in the column headers, Edit Columns, and the figures all time. Live first, then
 * scheduled, drafts and ended, each the one ending soonest first. A draft opens the builder where it was left; any
 * other row opens the Campaign. Campaign Performance's Top 5 opens it in a view (`?view=roi`, `?view=rate`), named in
 * the toolbar with an × back to the plain list; a Segment's Used In opens it filtered by that Segment (`?segment=`), a
 * Campaign's Goal by that goal (`?goal=`). Money reads in whole ringgit, as v1.1's `F.m`. Without the Mobile App there
 * are no Vouchers, so neither voucher column is offered (v1.1 `APP`).
 */
type CampaignListRow = {
    id: number;
    name: string;
    status: CampaignStatus;
    goal: GoalKey;
    timing: string | null;
    repeat: string | null;
    segment: string | null;
    segmentId: number | null;
    voucher: string | null;
    channels: SendChannel[];
    from: string | null;
    until: string | null;
    sent: number | null;
};

type Figures = { messaged: number | null; rate: number | null; used: number | null; optOuts: number | null; sales: number | null; cost: number; roi: number | null };

const props = defineProps<{
    campaigns: CampaignListRow[];
    figures: { asOf: string | null; unavailable: boolean; byCampaign?: Record<number, Figures> };
    can: { manage: boolean; mobileApp: boolean };
}>();

const dash = '—';
const STATUSES: CampaignStatus[] = ['running', 'paused', 'scheduled', 'draft', 'ended'];
const FAR = '9999-12-31';

const figuresOf = (row: CampaignListRow): Figures | null => props.figures.byCampaign?.[row.id] ?? null;
const promo = (row: CampaignListRow): boolean => row.timing === 'self_promote';
// An announcement asks nothing of its Members, so has no sales or return.
const judged = (row: CampaignListRow): boolean => row.goal !== 'announcement';
const typeOf = (row: CampaignListRow): string | null => campaignTypeLabel(row.timing, row.repeat);
const segmentOf = (row: CampaignListRow): string => row.segment ?? (promo(row) ? __('No messages sent') : __('No segment yet'));
const hrefOf = (row: CampaignListRow): string => (row.status === 'draft' ? `/campaigns/${row.id}/build` : `/campaigns/${row.id}`);
const voucherOf = (row: CampaignListRow): string => row.voucher ?? __('Message only');
const ringgit = (sen: number): string => formatMoneyWhole(sen, 'MYR');

/** Live first, then scheduled, drafts and ended; within each the one ending soonest, scheduled by start, ended latest first. */
function statusOrder(row: CampaignListRow): string {
    const rank = STATUSES.indexOf(row.status);

    if (row.status === 'ended') {
        // Latest end first: its digits counted down.
        return `${rank}|${(99_999_999 - Number((row.until ?? '0000-00-00').replaceAll('-', ''))).toString().padStart(8, '0')}`;
    }

    return `${rank}|${(row.status === 'scheduled' ? row.from : row.until) ?? FAR}`;
}

/** A column, the Edit Columns section it is listed under, and the value it sorts by. */
type CampaignColumn = LedgerColumn<CampaignListRow> & { section: string; sortBy: (row: CampaignListRow) => string | number | null };

const columns = computed<CampaignColumn[]>(() => {
    const campaign = __('Campaign');
    const how = __('Who and how');
    const when = __('When');
    const results = __('Results');
    const money = __('Cost and Return');
    const figure = (key: string, label: string, section: string, sortBy: (row: CampaignListRow) => number | null, format: (value: number) => string, width = 120): CampaignColumn => ({
        key,
        label,
        section,
        width,
        align: 'end',
        sortable: true,
        sortFirst: 'desc',
        sortBy,
        value: (row) => {
            const value = sortBy(row);

            return value === null ? dash : format(value);
        },
    });
    const goals = [...new Set(props.campaigns.map((row) => row.goal))].map((goal) => ({ value: goal, label: goalOf(goal).name }));
    const types = [...new Set(props.campaigns.map((row) => row.timing ?? ''))].filter(Boolean).map((timing) => ({ value: timing, label: campaignTypeLabel(timing, null)?.replace(/ \(.*\)$/, '') ?? timing }));
    const listOf = (values: string[]) => [...new Set(values)].sort((a, b) => a.localeCompare(b)).map((value) => ({ value, label: value }));
    const channels = [...new Set(props.campaigns.flatMap((row) => row.channels))].map((channel) => ({ value: channel, label: sendChannelLabel(channel) }));
    const segments = [...new Map(props.campaigns.filter((row) => row.segmentId !== null).map((row) => [String(row.segmentId), row.segment ?? ''])).entries()]
        .map(([value, label]) => ({ value, label }))
        .sort((a, b) => a.label.localeCompare(b.label));

    return [
        { key: 'name', label: __('Campaign'), section: '', width: 260, sortable: true, sortBy: (row) => row.name.toLowerCase(), value: (row) => row.name },
        {
            key: 'status',
            label: __('Status'),
            section: campaign,
            width: 120,
            sortable: true,
            filter: { kind: 'oneOf', options: STATUSES.map((status) => ({ value: status, label: campaignStatusLabel(status) })) },
            sortBy: statusOrder,
            value: (row) => campaignStatusLabel(row.status),
        },
        {
            key: 'goal',
            label: __('Goal'),
            section: campaign,
            width: 210,
            sortable: true,
            filter: { kind: 'oneOf', options: goals },
            sortBy: (row) => goalOf(row.goal).name,
            value: (row) => goalOf(row.goal).name,
        },
        {
            key: 'type',
            label: __('Type'),
            section: campaign,
            width: 130,
            sortable: true,
            filter: { kind: 'oneOf', options: types },
            sortBy: (row) => typeOf(row),
            value: (row) => typeOf(row) ?? dash,
        },
        {
            key: 'segment',
            label: __('Segment'),
            section: how,
            width: 200,
            sortable: true,
            filter: { kind: 'oneOf', options: segments },
            sortBy: (row) => row.segment?.toLowerCase() ?? null,
            value: segmentOf,
        },
        ...(props.can.mobileApp
            ? [
                  {
                      key: 'voucher',
                      label: __('Voucher'),
                      section: how,
                      width: 180,
                      sortable: true,
                      filter: { kind: 'oneOf' as const, options: listOf(props.campaigns.map(voucherOf)) },
                      sortBy: (row: CampaignListRow) => row.voucher?.toLowerCase() ?? null,
                      value: voucherOf,
                  },
              ]
            : []),
        {
            key: 'channels',
            label: __('Channels'),
            section: how,
            width: 200,
            sortable: true,
            filter: { kind: 'oneOf', options: channels },
            sortBy: (row) => row.channels.map(sendChannelLabel).join(', ') || null,
            value: (row) => row.channels.map(sendChannelLabel).join(', ') || dash,
        },
        { key: 'from', label: __('Starts'), section: when, width: 120, sortable: true, sortBy: (row) => row.from, value: (row) => (row.from ? formatDate(row.from) : dash) },
        {
            key: 'until',
            label: __('Ends'),
            section: when,
            width: 120,
            sortable: true,
            sortBy: (row) => row.until,
            value: (row) => (row.until ? formatDate(row.until) : row.from ? __('No end date') : dash),
        },
        { ...figure('messaged', __('Messaged'), results, (row) => figuresOf(row)?.messaged ?? null, formatNumber), tip: __('Consented members messaged, across every send.') },
        { ...figure('sent', __('Sent'), results, (row) => row.sent, formatNumber), tip: __('Messages that went out on any channel.') },
        { ...figure('rate', __('Response Rate'), results, (row) => figuresOf(row)?.rate ?? null, formatShare), tip: __('Members who ordered within 14 days of a message, out of those messaged.') },
        ...(props.can.mobileApp
            ? [{ ...figure('used', __('Vouchers Used'), results, (row) => (row.voucher ? (figuresOf(row)?.used ?? null) : null), formatNumber), tip: __('Vouchers from this campaign used on an order.') }]
            : []),
        { ...figure('optOuts', __('Opt-outs'), results, (row) => figuresOf(row)?.optOuts ?? null, formatNumber), tip: __('Members who opted out within 14 days of a message.') },
        {
            ...figure('sales', __('Attributable Sales'), money, (row) => (judged(row) ? (figuresOf(row)?.sales ?? null) : null), ringgit, 150),
            tip: __('Order value before discount within 14 days of a message, including organic repeat orders.'),
        },
        { ...figure('cost', __('Total Cost'), money, (row) => figuresOf(row)?.cost ?? null, ringgit), tip: __('Messaging, voucher discounts, bonus points and promotion spend.') },
        { ...figure('roi', __('Overall ROI'), money, (row) => (judged(row) ? (figuresOf(row)?.roi ?? null) : null), (roi) => roiText(roi).money), tip: __('Attributable sales minus total cost, for every RM 1 of cost.') },
    ];
});

/** The Campaign's name is always shown: Edit Columns lists the others. */
const pickable = computed(() => columns.value.filter((column) => column.key !== 'name'));
const DEFAULTS = ['status', 'goal', 'type', 'segment', 'messaged', 'rate', 'sales', 'cost', 'roi'];

/** Campaign Performance's views: the columns its card reads, sorted by its figure, named in the toolbar. */
type View = { label: () => string; columns: string[]; sort: LedgerSort };
const VIEWS: Record<string, View> = {
    roi: { label: () => __('Overall ROI'), columns: ['status', 'goal', 'type', 'segment', 'sales', 'cost', 'roi'], sort: { key: 'roi', descending: true } },
    rate: { label: () => __('Response Rate'), columns: ['status', 'goal', 'type', 'segment', 'messaged', 'rate'], sort: { key: 'rate', descending: true } },
};
const PLAIN_SORT: LedgerSort = { key: 'status', descending: false };
const view = ref<View | null>(VIEWS[new URLSearchParams(window.location.search).get('view') ?? ''] ?? null);

/** The columns shown, kept per browser; a view shows its own this once, and leaves the stored choice as it was. */
const COLUMNS_KEY = 'cdp.campaigns.columns';
const picked = useShownColumns(COLUMNS_KEY, { known: pickable.value.map((column) => column.key), defaults: DEFAULTS, initial: view.value?.columns });
const visible = computed(() => ['name', ...picked.value]);

const tab = ref<'all' | CampaignStatus>('all');
const search = ref('');
// A Segment's Used In opens the list filtered by that Segment (`?segment=`), a Campaign's Goal by that goal (`?goal=`),
// as `campaigns.html` takes any list column from its address.
const query = new URLSearchParams(window.location.search);
const linkedSegment = query.get('segment');
const linkedGoal = query.get('goal');
const filters = ref<LedgerFilters>({
    ...(linkedSegment && props.campaigns.some((row) => String(row.segmentId) === linkedSegment) ? { segment: { oneOf: [linkedSegment] } } : {}),
    ...(linkedGoal && props.campaigns.some((row) => row.goal === linkedGoal) ? { goal: { oneOf: [linkedGoal] } } : {}),
});
const sort = ref<LedgerSort>(view.value?.sort ?? PLAIN_SORT);

/** Clearing the view: the address drops it, with no request, and the list takes the plain list's columns and sort. */
function clearView(): void {
    const url = new URL(window.location.href);

    ['view', 'sort', 'dir'].forEach((key) => url.searchParams.delete(key));
    router.replace({ url: url.pathname + url.search + url.hash, preserveState: true, preserveScroll: true });
    view.value = null;
    picked.value = storedColumns(COLUMNS_KEY, { known: pickable.value.map((column) => column.key), defaults: DEFAULTS });
    sort.value = PLAIN_SORT;
}

const filtered = computed(() => search.value.trim() !== '' || Object.keys(filters.value).length > 0);

/** The Campaigns the search and the column filters leave, before the tab: what each tab counts. */
const matching = computed(() => {
    const words = search.value.trim().toLowerCase();
    const oneOf = (key: string): string[] => filters.value[key]?.oneOf ?? [];

    return props.campaigns
        .filter(
            (row) =>
                words === '' ||
                [row.name, goalOf(row.goal).name, typeOf(row) ?? '', row.segment ?? '', props.can.mobileApp ? (row.voucher ?? '') : '', row.channels.map(sendChannelLabel).join(' ')].join(' ').toLowerCase().includes(words),
        )
        .filter((row) => oneOf('status').length === 0 || oneOf('status').includes(row.status))
        .filter((row) => oneOf('goal').length === 0 || oneOf('goal').includes(row.goal))
        .filter((row) => oneOf('type').length === 0 || oneOf('type').includes(row.timing ?? ''))
        .filter((row) => oneOf('segment').length === 0 || oneOf('segment').includes(String(row.segmentId)))
        .filter((row) => oneOf('voucher').length === 0 || oneOf('voucher').includes(voucherOf(row)))
        .filter((row) => oneOf('channels').length === 0 || row.channels.some((channel) => oneOf('channels').includes(channel)));
});

const tabs = computed((): ListTab[] => [
    { key: 'all', label: __('All'), count: matching.value.length },
    ...STATUSES.map((status) => ({
        key: status,
        label: status === 'draft' ? __('Drafts') : campaignStatusLabel(status),
        count: matching.value.filter((row) => row.status === status).length,
    })),
]);

const rows = computed(() => {
    const column = columns.value.find((one) => one.key === sort.value.key) ?? columns.value[0];
    const direction = sort.value.descending ? -1 : 1;

    return matching.value
        .filter((row) => tab.value === 'all' || row.status === tab.value)
        .sort((a, b) => {
            const left = column.sortBy(a);
            const right = column.sortBy(b);

            // A Campaign with nothing to sort by goes last whichever way, then by name.
            if (left === null || right === null) {
                return left === right ? a.name.localeCompare(b.name) : left === null ? 1 : -1;
            }

            return (left < right ? -1 : left > right ? 1 : 0) * direction || a.name.localeCompare(b.name);
        });
});

function filterBy(key: string, value: LedgerFilterValue | null): void {
    const next = { ...filters.value };

    if (value === null) {
        delete next[key];
    } else {
        next[key] = value;
    }

    filters.value = next;
}

function clear(): void {
    search.value = '';
    filters.value = {};
}

const caption = computed(() =>
    props.figures.unavailable
        ? __('One-off, scheduled and self-promote campaigns. Their figures cannot be read right now.')
        : props.figures.asOf
          ? __('One-off, scheduled and self-promote campaigns, with every send inside them. Figures are all time, as of :date.', { date: formatDate(props.figures.asOf) })
          : __('One-off, scheduled and self-promote campaigns, with every send inside them. Figures are all time.'),
);
</script>

<template>
    <CdpLayout :title="__('All Campaigns')">
        <EmptyCard
            v-if="campaigns.length === 0"
            :title="__('No campaigns yet')"
            :line="__('Send members a message with an offer, or promote one yourself.')"
            :action="can.manage ? { label: __('Add Campaign'), href: '/campaigns/create' } : undefined"
            data-test="campaigns-empty"
        />

        <Panel v-else :title="__('All Campaigns')" :description="caption" panel-class="list-card" data-test="campaigns-card">
            <template #actions>
                <Link v-if="can.manage" href="/campaigns/create" class="page-btn" data-test="new-campaign"><IconPlus aria-hidden="true" />{{ __('Add Campaign') }}</Link>
            </template>

            <ListTabs v-model="tab" :tabs="tabs" :label="__('Status')" data-test="campaign-tabs" />

            <ListBar v-model:search="search" :placeholder="__('Search campaigns')" :count="__('Showing :shown of :total campaigns', { shown: formatNumber(rows.length), total: formatNumber(campaigns.length) })" :filtered="filtered" :view="view?.label()" @clear="clear" @clear-view="clearView">
                <EditColumns v-model="picked" :columns="pickable" :defaults="DEFAULTS" />
            </ListBar>

            <ListTable
                :columns="columns"
                :visible="visible"
                :rows="rows"
                :row-key="(row) => row.id"
                :row-href="hrefOf"
                :row-title="(row) => row.name"
                :sort="sort"
                :filters="filters"
                @sort="(next: LedgerSort) => (sort = next)"
                @filter="filterBy"
            >
                <template #cell-name="{ row, value }">
                    <Link v-if="row.status === 'draft'" :href="hrefOf(row)" class="seg-name" :data-test="`campaign-${row.id}`">
                        <span class="id-tile id-tile--camp" aria-hidden="true"><IconSpeakerphone /></span>
                        <b>{{ value }}</b>
                    </Link>
                    <RecordLink v-else :href="hrefOf(row)" :name="row.name" class="seg-name" :data-test="`campaign-${row.id}`">
                        <span class="id-tile id-tile--camp" aria-hidden="true"><component :is="promo(row) ? IconBrandInstagram : IconSpeakerphone" /></span>
                        <b>{{ value }}</b>
                    </RecordLink>
                </template>

                <template #cell-status="{ row, value }">
                    <span class="status-chip" :class="campaignStatusTone(row.status)">{{ value }}</span>
                </template>

                <template #cell-type="{ row, value }">
                    <span v-if="row.timing" class="tchip">{{ value }}</span>
                    <span v-else class="text-(--ink3)">{{ value }}</span>
                </template>

                <template #cell-segment="{ row, value }">
                    <span :class="{ 'text-(--ink3)': !row.segment }" :title="value">{{ value }}</span>
                </template>

                <template #empty>
                    <span data-test="no-campaigns">{{ __('No campaigns match this search or these filters.') }}</span>
                </template>
            </ListTable>
        </Panel>
    </CdpLayout>
</template>
