<script setup lang="ts">
import type { LedgerColumn, LedgerFilters, LedgerFilterValue, LedgerPage, LedgerSort } from '@genie/ui/components/ledger-table';
import { Link } from '@inertiajs/vue3';
import { IconChartPie, IconPlus } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import { useShownColumns } from '@/components/list/columns';
import EditColumns from '@/components/list/EditColumns.vue';
import ListBar from '@/components/list/ListBar.vue';
import ListTable from '@/components/list/ListTable.vue';
import ListTabs from '@/components/list/ListTabs.vue';
import type { ListTab } from '@/components/list/ListTabs.vue';
import RecordLink from '@/components/list/RecordLink.vue';
import EmptyCard from '@/components/page/EmptyCard.vue';
import PageBar from '@/components/page/PageBar.vue';
import Panel from '@/components/page/Panel.vue';
import TagChip from '@/components/page/TagChip.vue';
import { __, formatDate, formatDateTime, formatFixed, formatMoney, formatMoneyWhole, formatNumber, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { orderChannelLabel } from '@/loyalty';
import { rememberedLink } from '@/periodScope';
import { familyLabel, FAMILIES, ruleText, segmentStatus, segmentStatusLabel } from '@/segments';
import type { SegmentStatus } from '@/segments';
import { readSession, writeSession } from '@/session';
import { dayPartLabel } from '@/transactions';
import type { SegmentRow } from '@/types/cdp';

/**
 * All Segments (CDP prototype v1.1 `all-segments.html`): every Segment in one list card, its Status straight after
 * its name, its rule in words, its Family as a tag and its latest run's figures. Tabs by use (In Use: a Campaign sends
 * to it, or an Automation reaches its Members), a search, sortable and filterable columns, pages of 50 and Edit
 * Columns. The Segments are few, so the page holds them all and tabs, searches, sorts and pages them itself; a row
 * opens the Segment. The search, sort, filters, tab and page are kept for the session (v1.1 `tablefilter.js`), so Back
 * from a Segment finds the list as it was; a filter in the address (`?family=lifecycle`, `?name=lapsing`) starts the
 * list afresh with it.
 */
const props = defineProps<{
    segments: SegmentRow[];
    /** The figures' as-of date, or null before the warehouse's first build. */
    asOf: string | null;
    /** The warehouse could not be read: the shares are missing. */
    unavailable: boolean;
    /** Tier names by code, for rules on a tier. */
    tiers: Record<string, string>;
    /** The Tenant has the Mobile App: only then can an order use a voucher, so Average Order says "before vouchers". */
    mobileApp: boolean;
}>();

/** A Segment with a run but no Sales a Month: v1.1's reason on hover (`segments.html` `NOSALES`). */
const NO_SALES = (): string => __('No visits a month recorded, so no sales a month');

const dash = '—';
const orDash = <T,>(value: T | null, format: (value: T) => string): string => (value === null ? dash : format(value));

type Status = SegmentStatus;

const statusOf = (row: SegmentRow): Status => segmentStatus(row.archived, row.uses);
const statusLabel = segmentStatusLabel;

/** A column, the Edit Columns section it is listed under, and the value it sorts by. */
type SegmentColumn = LedgerColumn<SegmentRow> & { section: string; sortBy: (row: SegmentRow) => string | number | null };

const columns = computed<SegmentColumn[]>(() => {
    const segment = __('Segment');
    const size = __('Size');
    const behaviour = __('Behaviour');
    const number = (key: string, label: string, section: string, sortBy: (row: SegmentRow) => number | null, format: (value: number) => string, width = 130): SegmentColumn => ({
        key, label, section, width, align: 'end', sortable: true, sortFirst: 'desc', sortBy, value: (row) => orDash(sortBy(row), format),
    });

    return [
        { key: 'name', label: __('Segment'), section: '', width: 260, sortable: true, filter: { kind: 'contains' }, sortBy: (row) => row.name.toLowerCase(), value: (row) => row.name },
        // Straight after the Segment, as v1.1's `all-segments.html` (the order is the list's, whatever a browser stored).
        {
            key: 'status',
            label: __('Status'),
            section: segment,
            width: 130,
            sortable: true,
            filter: { kind: 'oneOf', options: (['in_use', 'not_used', 'archived'] as Status[]).map((status) => ({ value: status, label: statusLabel(status) })) },
            sortBy: (row) => statusOf(row),
            value: (row) => statusLabel(statusOf(row)),
        },
        { key: 'rule', label: __('Rule'), section: segment, width: 360, sortable: true, filter: { kind: 'contains' }, sortBy: (row) => ruleText(row.rules, props.tiers).toLowerCase(), value: (row) => ruleText(row.rules, props.tiers) },
        {
            key: 'family',
            label: __('Family'),
            section: segment,
            width: 140,
            sortable: true,
            filter: { kind: 'oneOf', options: [...FAMILIES, 'custom' as const].map((family) => ({ value: family, label: familyLabel(family) })) },
            // The prototype's order, the Tenant's own last.
            sortBy: (row) => (row.family === null ? FAMILIES.length : FAMILIES.indexOf(row.family)),
            value: (row) => familyLabel(row.family ?? 'custom'),
        },
        number('members', __('Members'), size, (row) => row.members, formatNumber, 120),
        number('share', __('Share of Members'), size, (row) => row.share, formatShare, 160),
        // v1.1 `all-segments.html`: visits to one place ("2.0"), sales in whole ringgit (`fmt.m`), Average Order in sen (`fmt.m2`).
        number('visits', __('Visits a Month'), behaviour, (row) => row.visitsPerMonth, (visits) => formatFixed(visits, 1), 140),
        { ...number('sales', __('Sales a Month'), behaviour, (row) => row.salesPerMonth, (sen) => formatMoneyWhole(sen, 'MYR'), 150), tip: __('Members times average order times visits a month.') },
        {
            ...number('spend', __('Average Order'), behaviour, (row) => row.spendPerVisit, (sen) => formatMoney(Math.round(sen), 'MYR'), 140),
            tip: props.mobileApp ? __('Average member order value, before vouchers.') : __('Average member order value.'),
        },
        // v1.1 `all-segments.html`, off by default: the channels with about a tenth or more of the Segment's visits, most first.
        {
            key: 'channels',
            label: __('Main Order Channels'),
            section: behaviour,
            width: 220,
            filter: { kind: 'oneOf', options: channelOptions.value },
            sortBy: (row) => (row.mainChannels === null || row.mainChannels.length === 0 ? null : row.mainChannels.map(orderChannelLabel).join(', ')),
            value: (row) => (row.mainChannels === null || row.mainChannels.length === 0 ? dash : row.mainChannels.map(orderChannelLabel).join(', ')),
        },
        { key: 'dayPart', label: __('Main Day Part'), section: behaviour, width: 140, sortable: true, sortBy: (row) => row.mainDayPart, value: (row) => orDash(row.mainDayPart, dayPartLabel) },
        { key: 'version', label: __('Version'), section: segment, width: 100, align: 'end', sortable: true, sortBy: (row) => row.version, value: (row) => formatNumber(row.version) },
        { key: 'saved', label: __('Last Saved'), section: segment, width: 190, sortable: true, sortFirst: 'desc', sortBy: (row) => row.savedAt, value: (row) => formatDateTime(row.savedAt) },
    ];
});

/** The order channels any Segment's run found main, for Main Order Channels' filter. */
const channelOptions = computed(() =>
    [...new Set(props.segments.flatMap((row) => row.mainChannels ?? []))].sort().map((channel) => ({ value: channel, label: orderChannelLabel(channel) })),
);

/** The Segment's name is always shown: Edit Columns lists the others. */
const pickable = computed(() => columns.value.filter((column) => column.key !== 'name'));
const DEFAULTS = ['status', 'rule', 'family', 'members', 'share', 'visits', 'sales', 'spend'];

/** The columns shown, kept per browser. Family took Kind's place (HITL 21), so a choice with Kind shows Family. */
const picked = useShownColumns('cdp.segments.columns', { known: pickable.value.map((column) => column.key), defaults: DEFAULTS, renamed: { kind: 'family' } });
const visible = computed(() => ['name', ...picked.value]);

type Tab = 'all' | 'in_use' | 'not_used';

/** What the list keeps for the session, and the address it was left at. */
type ListState = { search: string; sort: LedgerSort; filters: LedgerFilters; tab: Tab; page: number; url: string };

const STATE_KEY = 'cdp.segments.list';
const PER_PAGE = 50;

/**
 * A filter on any filterable column from the address (v1.1 `urlFilters`): the text a Segment or Rule contains, or the
 * values of Status, Family or Main Order Channels, each value its own parameter. A Segment page's Family opens the
 * list filtered by it (`?family=`, `segment.html` `entityLinks`).
 */
function addressFilters(): LedgerFilters {
    const query = new URLSearchParams(window.location.search);
    const out: LedgerFilters = {};

    for (const column of columns.value) {
        const spec = column.filter;
        const values = query.getAll(column.key).filter((value) => value.trim() !== '');

        if (spec?.kind === 'contains' && values.length > 0) {
            out[column.key] = { contains: values[values.length - 1] };
        } else if (spec?.kind === 'oneOf') {
            // Only values the filter offers: a stale or mistyped one is left out rather than empty the list.
            const offered = [...new Set(values)].filter((value) => spec.options.some((option) => option.value === value));

            if (offered.length > 0) {
                out[column.key] = { oneOf: offered };
            }
        }
    }

    return out;
}

/** The kept state, unless the address carries filters it was not left with: then the address's filters, afresh. */
function startingState(): ListState {
    const here = window.location.search;
    const fromAddress = addressFilters();
    const kept = readSession<ListState>(STATE_KEY);
    const fresh: ListState = { search: '', sort: { key: 'members', descending: true }, filters: fromAddress, tab: 'all', page: 1, url: here };

    if (kept === null || (Object.keys(fromAddress).length > 0 && kept.url !== here)) {
        return fresh;
    }

    const known = new Set(columns.value.filter((column) => column.filter).map((column) => column.key));

    return {
        search: typeof kept.search === 'string' ? kept.search : '',
        sort: kept.sort && columns.value.some((column) => column.key === kept.sort.key) ? kept.sort : fresh.sort,
        filters: Object.fromEntries(Object.entries(kept.filters ?? {}).filter(([key]) => known.has(key))),
        tab: (['all', 'in_use', 'not_used'] as Tab[]).includes(kept.tab) ? kept.tab : 'all',
        page: Number.isInteger(kept.page) && kept.page > 0 ? kept.page : 1,
        url: here,
    };
}

const start = startingState();

/**
 * The prototype's tabs, All, In Use and Not Used, over the Segments that are not archived. The prototype has no
 * archive: an archived Segment is listed only when the Status filter asks for Archived (HITL 22, 52).
 */
const tab = ref<Tab>(start.tab);
const search = ref(start.search);
const filters = ref<LedgerFilters>(start.filters);
const sort = ref<LedgerSort>(start.sort);
const pageNumber = ref(start.page);

watch([search, filters, tab, sort], () => (pageNumber.value = 1));
watch([search, filters, tab, sort, pageNumber], () =>
    writeSession(STATE_KEY, { search: search.value, sort: sort.value, filters: filters.value, tab: tab.value, page: pageNumber.value, url: start.url } satisfies ListState),
);

const filtered = computed(() => search.value.trim() !== '' || Object.keys(filters.value).length > 0);

/** Whether a row passes a column's filter: text it contains, or any of the values ticked. */
function passes(row: SegmentRow, key: string, value: LedgerFilterValue): boolean {
    const text = value.contains?.trim().toLowerCase() ?? '';
    const ticked = value.oneOf ?? [];

    switch (key) {
        case 'name':
            return row.name.toLowerCase().includes(text);
        case 'rule':
            return ruleText(row.rules, props.tiers).toLowerCase().includes(text);
        case 'family':
            return ticked.length === 0 || ticked.includes(row.family ?? 'custom');
        case 'channels':
            return ticked.length === 0 || (row.mainChannels ?? []).some((channel) => ticked.includes(channel));
        default:
            return true;
    }
}

/** The Segments the search and the column filters leave, before the tab: what each tab counts (`tablefilter.js`). */
const matching = computed(() => {
    const words = search.value.trim().toLowerCase();
    const statuses = filters.value.status?.oneOf ?? [];

    return props.segments
        .filter((row) => words === '' || row.name.toLowerCase().includes(words) || ruleText(row.rules, props.tiers).toLowerCase().includes(words))
        .filter((row) => Object.entries(filters.value).every(([key, value]) => passes(row, key, value)))
        .filter((row) => (statuses.length === 0 ? !row.archived : statuses.includes(statusOf(row))));
});

const segmentTabs = computed((): ListTab[] => {
    const count = (status: Status): number => matching.value.filter((row) => statusOf(row) === status).length;

    return [
        { key: 'all', label: __('All'), count: matching.value.length },
        { key: 'in_use', label: __('In Use'), count: count('in_use') },
        { key: 'not_used', label: __('Not Used'), count: count('not_used') },
    ];
});

const rows = computed(() => {
    const column = columns.value.find((one) => one.key === sort.value.key) ?? columns.value[0];
    const direction = sort.value.descending ? -1 : 1;

    return matching.value
        .filter((row) => tab.value === 'all' || statusOf(row) === tab.value)
        .sort((a, b) => {
            const left = column.sortBy(a);
            const right = column.sortBy(b);

            // A Segment with no figure goes last whichever way, then by name.
            if (left === null || right === null) {
                return left === right ? a.name.localeCompare(b.name) : left === null ? 1 : -1;
            }

            return (left < right ? -1 : left > right ? 1 : 0) * direction || a.name.localeCompare(b.name);
        });
});

const page = computed((): LedgerPage => {
    const total = rows.value.length;
    const lastPage = Math.max(1, Math.ceil(total / PER_PAGE));
    const current = Math.min(pageNumber.value, lastPage);

    return { page: current, lastPage, from: total === 0 ? 0 : (current - 1) * PER_PAGE + 1, to: Math.min(current * PER_PAGE, total), total };
});

const pageRows = computed(() => rows.value.slice((page.value.page - 1) * PER_PAGE, page.value.page * PER_PAGE));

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

/** Out of every Segment that is not archived, or every Segment once the Status filter asks for Archived. */
const shownOf = computed(() => props.segments.filter((row) => !row.archived || (filters.value.status?.oneOf ?? []).includes('archived')).length);
</script>

<template>
    <CdpLayout :title="__('All Segments')">
        <PageBar :scope="__('Each segment and the members it matches today')">
            <Link href="/segments/create" class="page-btn" data-test="add-segment"><IconPlus aria-hidden="true" />{{ __('Add Segment') }}</Link>
        </PageBar>

        <EmptyCard
            v-if="segments.length === 0"
            :title="__('No segments yet')"
            :line="__('A segment groups members by what they do, to message or compare.')"
            :action="{ label: __('Add Segment'), href: '/segments/create' }"
            data-test="segments-empty"
        />

        <Panel v-else :title="__('All Segments')" panel-class="list-card" data-test="segments-card">

            <ListTabs v-model="tab" :tabs="segmentTabs" :label="__('Segment views')" data-test="segment-tabs" />

            <ListBar v-model:search="search" :placeholder="__('Search segments')" :count="__('Showing :shown of :total segments', { shown: formatNumber(rows.length), total: formatNumber(shownOf) })" :filtered="filtered" @clear="clear">
                <EditColumns v-model="picked" :columns="pickable" :defaults="DEFAULTS" />
            </ListBar>

            <ListTable
                :columns="columns"
                :visible="visible"
                :rows="pageRows"
                :page="page"
                :row-key="(row) => row.id"
                :row-href="(row) => rememberedLink(`/segments/${row.id}`)"
                :row-title="(row) => row.name"
                :sort="sort"
                :filters="filters"
                @sort="(next: LedgerSort) => (sort = next)"
                @filter="filterBy"
                @page="(next: number) => (pageNumber = next)"
            >
                <template #cell-name="{ row, value }">
                    <RecordLink :href="`/segments/${row.id}`" :name="row.name" class="seg-name" :data-test="`segment-${row.id}`">
                        <span class="id-tile id-tile--seg" aria-hidden="true"><IconChartPie /></span>
                        <b>{{ value }}</b>
                    </RecordLink>
                </template>

                <template #cell-rule="{ value }">
                    <span :title="value">{{ value }}</span>
                </template>

                <!-- A quiet tag (v1.1 \`tagChip\`): a family is a kind, not a state. -->
                <template #cell-family="{ value }">
                    <TagChip>{{ value }}</TagChip>
                </template>

                <template #cell-sales="{ row, value }">
                    <span v-if="row.members !== null && row.salesPerMonth === null" :title="NO_SALES()" :aria-label="NO_SALES()" data-test="no-sales">{{ value }}</span>
                    <template v-else>{{ value }}</template>
                </template>

                <template #cell-status="{ row, value }">
                    <span v-if="statusOf(row) === 'in_use'" class="status-chip status-chip--good" :title="__('Used by :count Campaigns and Automations', { count: formatNumber(row.uses) })">{{ value }}</span>
                    <span v-else class="status-chip status-chip--muted">{{ value }}</span>
                </template>

                <template #empty>
                    <span data-test="no-segments">{{ __('No segments match this search or these filters.') }}</span>
                </template>
            </ListTable>

            <p v-if="asOf || unavailable" class="list-note" data-test="segments-note">
                {{ unavailable ? __('The figures could not be read just now; the Segments are all here.') : __('Members as each Segment\'s latest run counted them, to :date.', { date: formatDate(asOf!) }) }}
            </p>
        </Panel>
    </CdpLayout>
</template>
