<script setup lang="ts">
import type { LedgerColumn, LedgerFilters, LedgerFilterValue, LedgerPage, LedgerSort } from '@genie/ui/components/ledger-table';
import { Link, router } from '@inertiajs/vue3';
import { IconPlus, IconSettings, IconTicket } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import { storedColumns, useShownColumns } from '@/components/list/columns';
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
import { __, formatDate, formatMoney, formatNumber, formatPercent, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import type { AnalyticsPeriod, VoucherIssueSource, VoucherListFigures, VoucherListRow } from '@/types/cdp';
import {
    capsText,
    issueSourceLabel,
    termsText,
    validForText,
    VOUCHER_TYPES,
    voucherPageHref,
    voucherStageLabel,
    voucherStageNote,
    voucherStageTone,
    voucherTypeName,
    voucherTypeOf,
    whenText,
    whoCanUseShort,
} from '@/vouchers';
import type { VoucherStage } from '@/vouchers';

/**
 * All Vouchers (CDP prototype v1.1 `vouchers.html`): every Voucher in one list card, under the period bar. Tabs by
 * where it is in its life, in v1.1's order (Running, Scheduled, Paused, Ready, Drafts, Ended), as the server works it
 * out (HITL 104); a search over the name, Type and Distribution, sortable columns, Edit Columns and pages of 50 rows
 * (`tablefilter.js`). Every per-voucher figure is a column (`voucher-model.js` `listCols`), in the chosen dates as
 * Voucher Performance counts them, Outstanding as at today. Vouchers are few, so the page holds them all and tabs,
 * searches, sorts and pages them itself; a row opens the Voucher. A Voucher's Type and Distribution links open it
 * filtered by them (`?type=`, `?given=`, as `vouchers.html` takes `type` and `dist`), and the address opens it in a
 * named view (`?view=acquisition`, `roi`, `rate`) or sorted by a column (`?sort=used&dir=desc`).
 */
const props = defineProps<{ vouchers: VoucherListRow[]; period: AnalyticsPeriod | null; firstOrderOn: string | null; asOf: string }>();

const dash = '—';
/** Rows on a page (`tablefilter.js` `PER`). */
const PER_PAGE = 50;

const stageOf = (row: VoucherListRow): VoucherStage => row.stage.key;
/** A Draft is an unfinished save (ADR-041 §3): its terms may be missing, so its terms' columns show a dash. */
const draft = (row: VoucherListRow): boolean => row.status === 'draft';
/** A draft not named yet, as its page names it. */
const nameOf = (row: VoucherListRow): string => row.name || __('Untitled draft');
const STAGE_ORDER: VoucherStage[] = ['running', 'scheduled', 'paused', 'ready', 'draft', 'ended'];

/** The Types and the ways of giving the Vouchers have, the filters' choices. */
const types = computed(() => VOUCHER_TYPES.filter((type) => props.vouchers.some((row) => voucherTypeOf(row) === type)).map((type) => ({ value: type, label: voucherTypeName(type) })));
const sources = computed(() =>
    [...new Set(props.vouchers.flatMap((row) => row.givenThrough))].sort().map((source) => ({ value: source, label: issueSourceLabel(source) })),
);

/**
 * A Voucher's figure in the chosen dates. Before the first POS Order there are no dates to count in, so Issued, Used
 * and Discount Given are all its copies' so far and the rest have nothing to show.
 */
function figure(row: VoucherListRow, key: keyof VoucherListFigures): number | null {
    if (row.figures !== null) {
        return row.figures[key];
    }

    return key === 'issued' || key === 'used' ? row.counts[key] : key === 'discount' ? row.counts.discount : null;
}

/** A column, the Edit Columns section it is listed under, and the value it sorts by. */
type VoucherColumn = LedgerColumn<VoucherListRow> & { section: string; sortBy: (row: VoucherListRow) => string | number | null };

const columns = computed<VoucherColumn[]>(() => {
    const voucher = __('Voucher');
    const issuing = __('Issuing');
    const terms = __('Terms');
    const results = __('Results');
    const acquisition = __('Acquisition and Retention');
    const ringgit = (sen: number): string => formatMoney(sen, 'MYR');
    /** A figure column: shown as `format` gives it, a dash for none (and for none at all where v1.1 leaves a nil count blank). */
    const count = (
        key: string,
        label: string,
        section: string,
        sortBy: (row: VoucherListRow) => number | null,
        { format = formatNumber, blankZero = false, width = 110, tip }: { format?: (value: number) => string; blankZero?: boolean; width?: number; tip?: string } = {},
    ): VoucherColumn => ({
        key,
        label,
        section,
        width,
        tip,
        align: 'end',
        sortable: true,
        sortFirst: 'desc',
        sortBy,
        value: (row) => {
            const value = sortBy(row);

            return value === null || (blankZero && value === 0) ? dash : format(value);
        },
    });

    return [
        { key: 'name', label: __('Voucher'), section: '', width: 250, sortable: true, sortBy: (row) => nameOf(row).toLowerCase(), value: nameOf },
        // Second and shown by default, as v1.1's `VM.listCols`; sorted in v1.1's order of stages.
        { key: 'status', label: __('Status'), section: voucher, width: 120, sortable: true, sortBy: (row) => STAGE_ORDER.indexOf(stageOf(row)), value: (row) => voucherStageLabel(stageOf(row)) },
        {
            key: 'type',
            label: __('Type'),
            section: voucher,
            width: 130,
            sortable: true,
            filter: { kind: 'oneOf', options: types.value },
            sortBy: (row) => voucherTypeName(voucherTypeOf(row)),
            value: (row) => voucherTypeName(voucherTypeOf(row)),
        },
        {
            key: 'given',
            label: __('Given Through'),
            section: issuing,
            width: 180,
            sortable: true,
            filter: { kind: 'oneOf', options: sources.value },
            sortBy: (row) => row.givenThrough.map(issueSourceLabel).join(', ') || null,
            value: (row) => row.givenThrough.map(issueSourceLabel).join(', ') || dash,
        },
        {
            key: 'segments',
            label: __('Segments'),
            section: issuing,
            width: 200,
            sortable: true,
            sortBy: (row) => row.segments.join(', ').toLowerCase() || null,
            value: (row) => row.segments.join(', ') || dash,
        },
        // What a Reward in the shop asks for it: each price once, the lowest first.
        {
            key: 'points',
            label: __('Points Price'),
            section: issuing,
            width: 120,
            align: 'end',
            sortable: true,
            sortFirst: 'desc',
            sortBy: (row) => row.pointsPrices[0] ?? null,
            value: (row) => row.pointsPrices.map(formatNumber).join(', ') || dash,
        },
        // Who can use it (v1.1's Eligible Tiers): all Members, or its tiers or Segments by name.
        { key: 'tiers', label: __('Eligible Tiers'), section: issuing, width: 130, sortable: true, sortBy: (row) => whoCanUseShort(row.who) ?? '', value: (row) => whoCanUseShort(row.who) ?? dash },
        // The days it is issued in, its first to its last (v1.1 `V.issueWindow`).
        {
            key: 'from',
            label: __('Issuing From'),
            section: issuing,
            width: 130,
            sortable: true,
            sortBy: (row) => row.terms.valid_from,
            value: (row) => (row.terms.valid_from ? formatDate(row.terms.valid_from) : dash),
        },
        {
            key: 'to',
            label: __('Issuing To'),
            section: issuing,
            width: 130,
            sortable: true,
            sortBy: (row) => row.terms.valid_until || null,
            value: (row) => (row.terms.valid_until ? formatDate(row.terms.valid_until) : draft(row) ? dash : __('Ongoing')),
        },
        { key: 'validFor', label: __('Valid For'), section: terms, width: 140, sortable: true, sortBy: (row) => (row.validity.mode === 'days' ? (row.validity.days ?? 0) : row.validity.mode), value: (row) => (draft(row) ? dash : validForText(row.validity, row.terms.valid_until)) },
        { key: 'when', label: __('Days and Times'), section: terms, width: 170, sortable: true, sortBy: (row) => whenText(row.terms), value: (row) => (draft(row) ? dash : whenText(row.terms)) },
        { key: 'terms', label: __('Terms'), section: terms, width: 360, sortable: false, sortBy: () => null, value: (row) => (draft(row) ? dash : termsText(row.terms)) },
        { key: 'cap', label: __('Cap'), section: terms, width: 220, sortable: false, sortBy: () => null, value: (row) => capsText(row.caps) ?? dash },
        count('issued', __('Issued'), results, (row) => figure(row, 'issued'), { blankZero: true }),
        count('used', __('Used'), results, (row) => figure(row, 'used'), { blankZero: true }),
        count('rate', __('Use Rate'), results, (row) => figure(row, 'useRate'), { format: formatShare, tip: __('Used as a share of those issued.') }),
        count('discount', __('Discount Given'), results, (row) => figure(row, 'discount'), { format: ringgit, blankZero: true, width: 140, tip: __('Vouchers used, times what each use cost the brand.') }),
        count('sales', __('Voucher Order Sales'), results, (row) => figure(row, 'sales'), {
            format: ringgit,
            blankZero: true,
            width: 170,
            tip: __('Order value, before the discount, of orders where the voucher was used.'),
        }),
        count('roi', __('Voucher ROI'), results, (row) => figure(row, 'roi'), {
            format: (roi) => formatMoney(Math.round(roi * 100), 'MYR'),
            width: 120,
            tip: __('(Voucher order sales less discount) divided by discount.'),
        }),
        count('outstanding', __('Outstanding'), results, (row) => figure(row, 'outstanding'), { tip: __('Issued, not used and still valid, as at :day.', { day: formatDate(props.asOf) }) }),
        count('spent', __('Points Spent'), results, (row) => figure(row, 'pointsSpent'), { blankZero: true, width: 120, tip: __('Points members spent claiming it, in the chosen dates.') }),
        // Ours: copies held on an order now.
        count('held', __('Held Now'), results, (row) => row.counts.held),
        count('users', __('Users'), acquisition, (row) => figure(row, 'users'), {
            tip: __('Members who used the voucher. A campaign counts each member once, however many of its sends they used.'),
        }),
        count('new', __('New Members'), acquisition, (row) => figure(row, 'new'), { width: 130, tip: __("Uses on a member's first order.") }),
        // Won back from Dormant only (HITL 33), as Voucher Performance counts them.
        count('wonBack', __('Won Back'), acquisition, (row) => figure(row, 'wonBack'), { tip: __('Uses by members who were Dormant before.') }),
        count('regular', __('Regulars'), acquisition, (row) => figure(row, 'regular'), { tip: __('Uses by members who were neither new nor won back.') }),
        count('back30', __('Back Within 30 Days'), acquisition, (row) => figure(row, 'back30'), {
            format: formatPercent,
            width: 170,
            tip: __('Share of voucher users who ordered again with no voucher within 30 days.'),
        }),
        count('back60', __('Back Within 60 Days'), acquisition, (row) => figure(row, 'back60'), {
            format: formatPercent,
            width: 170,
            tip: __('Share of voucher users who ordered again with no voucher within 60 days.'),
        }),
    ];
});

/** The Voucher's name is always shown: Edit Columns lists the others. */
const pickable = computed(() => columns.value.filter((column) => column.key !== 'name'));
/** v1.1's columns on to begin with; a choice staff saved in Edit Columns still stands (useShownColumns). */
const DEFAULTS = ['status', 'type', 'given', 'segments', 'from', 'validFor', 'issued', 'used', 'rate'];
const COLUMNS_KEY = 'cdp.vouchers.columns';
/** Value Given is v1.1's Discount Given now, and Valid Until its Issuing To: a choice stored under the old keys still reads. */
const RENAMED = { valueGiven: 'discount', until: 'to' };
const known = (): string[] => pickable.value.map((column) => column.key);

/** Voucher Performance's views (`vouchers.html` `VVIEWS`): the columns its panel reads, sorted by its figure, named in the toolbar. */
type View = { label: () => string; columns: string[] | null; sort: LedgerSort };
const VIEWS: Record<string, View> = {
    acquisition: { label: () => __('Acquisition and Retention'), columns: ['status', 'given', 'users', 'new', 'wonBack', 'regular', 'back30', 'back60'], sort: { key: 'new', descending: true } },
    roi: { label: () => __('Voucher ROI'), columns: ['status', 'type', 'given', 'used', 'discount', 'sales', 'roi'], sort: { key: 'roi', descending: true } },
    rate: { label: () => __('Use Rate'), columns: ['status', 'type', 'given', 'issued', 'used', 'rate'], sort: { key: 'rate', descending: true } },
};
const PLAIN_SORT: LedgerSort = { key: 'status', descending: false };

/**
 * The view the address asks for (`tablefilter.js` `viewOf`): `?view=` names one; `?sort=` picks the view sorted by that
 * column, or else the list's own columns with it shown, sorted by it, a figure biggest first and words A to Z, which
 * `&dir=asc` or `desc` turns.
 */
function addressedView(): View | null {
    const query = new URLSearchParams(window.location.search);
    const sortKey = query.get('sort');
    const column = sortKey === null ? undefined : columns.value.find((one) => one.key === sortKey && one.sortable !== false);
    const dir = query.get('dir');
    const named = VIEWS[query.get('view') ?? ''] ?? (column ? Object.values(VIEWS).find((one) => one.sort.key === column.key) : undefined) ?? null;

    if (!column) {
        return named;
    }

    const first = column.sortFirst ?? (column.align === 'end' ? 'desc' : 'asc');
    const descending = dir === 'asc' ? false : dir === 'desc' ? true : named?.sort.key === column.key ? named.sort.descending : first === 'desc';
    const label = column.label;

    return named ? { ...named, sort: { key: column.key, descending } } : { label: () => __('Sorted by :column', { column: label }), columns: null, sort: { key: column.key, descending } };
}

const view = ref<View | null>(addressedView());

/** The columns shown, kept per browser; a view shows its own this once, and leaves the stored choice as it was. */
function viewColumns(open: View | null): string[] | null {
    if (open === null) {
        return null;
    }

    if (open.columns !== null) {
        return open.columns;
    }

    const stored = storedColumns(COLUMNS_KEY, { known: known(), defaults: DEFAULTS, renamed: RENAMED });

    return stored.includes(open.sort.key) || open.sort.key === 'name' ? stored : [...stored, open.sort.key];
}

const picked = useShownColumns(COLUMNS_KEY, { known: known(), defaults: DEFAULTS, renamed: RENAMED, initial: viewColumns(view.value) });
const visible = computed(() => ['name', ...picked.value]);

/** The prototype's All, Running, Scheduled, Paused, Ready, Drafts and Ended. */
const tab = ref<'all' | VoucherStage>('all');
const search = ref('');

/** A Voucher's Type or Distribution link opens the list filtered by it: `?type=amount`, `?given=campaign,automation`. */
function linkedFilters(): LedgerFilters {
    const query = new URLSearchParams(window.location.search);
    const named = (key: string, options: string[]): string[] => (query.get(key) ?? '').split(',').filter((value) => options.includes(value));
    const type = named('type', types.value.map((option) => option.value));
    const given = named('given', sources.value.map((option) => option.value));

    return { ...(type.length ? { type: { oneOf: type } } : {}), ...(given.length ? { given: { oneOf: given } } : {}) };
}

const filters = ref<LedgerFilters>(linkedFilters());
/** Opens on Status, in v1.1's order of stages (`vouchers.html` `sort: {k: 'status', dir: 1}`), or on its view's. */
const sort = ref<LedgerSort>(view.value?.sort ?? PLAIN_SORT);

/** Clearing the view: the address drops it, with no request, and the list takes the plain list's columns and sort. */
function clearView(): void {
    const url = new URL(window.location.href);

    ['view', 'sort', 'dir'].forEach((key) => url.searchParams.delete(key));
    router.replace({ url: url.pathname + url.search + url.hash, preserveState: true, preserveScroll: true });
    view.value = null;
    picked.value = storedColumns(COLUMNS_KEY, { known: known(), defaults: DEFAULTS, renamed: RENAMED });
    sort.value = PLAIN_SORT;
}

const filtered = computed(() => search.value.trim() !== '' || Object.keys(filters.value).length > 0);

/** The Vouchers the search and the column filters leave, before the tab: what each tab counts (`tablefilter.js`). */
const matching = computed(() => {
    const words = search.value.trim().toLowerCase();
    const typesPicked = filters.value.type?.oneOf ?? [];
    const given = (filters.value.given?.oneOf ?? []) as VoucherIssueSource[];

    // v1.1 searches the name, Type and Distribution (`VM.LIST.search`).
    return props.vouchers
        .filter((row) => words === '' || [nameOf(row), voucherTypeName(voucherTypeOf(row)), ...row.givenThrough.map(issueSourceLabel)].join(' ').toLowerCase().includes(words))
        .filter((row) => typesPicked.length === 0 || typesPicked.includes(voucherTypeOf(row)))
        .filter((row) => given.length === 0 || row.givenThrough.some((source) => given.includes(source)));
});

const voucherTabs = computed((): ListTab[] => {
    const count = (stage: VoucherStage): number => matching.value.filter((row) => stageOf(row) === stage).length;

    return [
        { key: 'all', label: __('All'), count: matching.value.length },
        { key: 'running', label: __('Running'), count: count('running') },
        { key: 'scheduled', label: __('Scheduled'), count: count('scheduled') },
        { key: 'paused', label: __('Paused'), count: count('paused') },
        { key: 'ready', label: __('Ready'), count: count('ready') },
        { key: 'draft', label: __('Drafts'), count: count('draft') },
        { key: 'ended', label: __('Ended'), count: count('ended') },
    ];
});

const rows = computed(() => {
    const column = columns.value.find((one) => one.key === sort.value.key) ?? columns.value[0];
    const direction = sort.value.descending ? -1 : 1;

    return matching.value
        .filter((row) => tab.value === 'all' || stageOf(row) === tab.value)
        .sort((a, b) => {
            const left = column.sortBy(a);
            const right = column.sortBy(b);

            // A Voucher with nothing to sort by goes last whichever way, then by name.
            if (left === null || right === null) {
                return left === right ? a.name.localeCompare(b.name) : left === null ? 1 : -1;
            }

            return (left < right ? -1 : left > right ? 1 : 0) * direction || a.name.localeCompare(b.name);
        });
});

/** The page of rows shown; any change to what is listed or its order goes back to the first. */
const pageNumber = ref(1);
watch([search, filters, tab, sort], () => (pageNumber.value = 1));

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

</script>

<template>
    <CdpLayout :title="__('All Vouchers')">
        <!-- The chosen dates the figures count in (v1.1 `period:'live'`), with no Previous Period: none is compared here. -->
        <PeriodPicker v-if="vouchers.length > 0 && period && firstOrderOn" :period="period" :first-order-on="firstOrderOn" :as-of="asOf" />

        <!-- With no list card to hold it, Voucher Settings stays reachable from here (HITL 47). -->
        <PageBar v-if="vouchers.length === 0">
            <Link href="/vouchers/settings" class="page-btn page-btn--sec" data-test="voucher-settings-link"><IconSettings aria-hidden="true" />{{ __('Voucher Settings') }}</Link>
        </PageBar>

        <EmptyCard
            v-if="vouchers.length === 0"
            :title="__('No vouchers yet')"
            :line="__('Make an offer members can use at the counter or online.')"
            :action="{ label: __('Add Voucher'), href: '/vouchers/create' }"
            data-test="vouchers-empty"
        />

        <Panel v-else :title="__('All Vouchers')" :description="__('Every voucher, drafts included.')" panel-class="list-card" data-test="vouchers-card">
            <template #actions>
                <!-- The CDP's own settings page, reached from here rather than the sidebar (HITL 47). -->
                <Link href="/vouchers/settings" class="page-btn page-btn--sec" data-test="voucher-settings-link"><IconSettings aria-hidden="true" />{{ __('Voucher Settings') }}</Link>
                <Link href="/vouchers/create" class="page-btn" data-test="new-voucher"><IconPlus aria-hidden="true" />{{ __('Add Voucher') }}</Link>
            </template>

            <ListTabs v-model="tab" :tabs="voucherTabs" :label="__('Voucher views')" data-test="voucher-tabs" />

            <ListBar v-model:search="search" :placeholder="__('Search vouchers')" :count="__('Showing :shown of :total vouchers', { shown: formatNumber(rows.length), total: formatNumber(vouchers.length) })" :filtered="filtered" :view="view?.label()" @clear="clear" @clear-view="clearView">
                <EditColumns v-model="picked" :columns="pickable" :defaults="DEFAULTS" />
            </ListBar>

            <ListTable
                :columns="columns"
                :visible="visible"
                :rows="pageRows"
                :page="page"
                :row-key="(row) => row.id"
                :row-href="(row) => voucherPageHref(row.id, period?.query)"
                :row-title="nameOf"
                :sort="sort"
                :filters="filters"
                @sort="(next: LedgerSort) => (sort = next)"
                @filter="filterBy"
                @page="(next: number) => (pageNumber = next)"
            >
                <template #cell-name="{ row, value }">
                    <RecordLink :href="voucherPageHref(row.id, period?.query)" :name="row.name" class="seg-name" :data-test="`voucher-${row.id}`">
                        <span class="id-tile id-tile--vch" aria-hidden="true"><IconTicket /></span>
                        <b>{{ value }}</b>
                    </RecordLink>
                </template>

                <template #cell-status="{ row, value }">
                    <span class="status-chip" :class="voucherStageTone(stageOf(row))" :title="voucherStageNote(row.stage) ?? undefined" :data-test="`voucher-${row.id}-stage`">{{ value }}</span>
                </template>

                <!-- A tag chip, as v1.1's (`voucher-model.js` `tagChip(x.type)`). -->
                <template #cell-type="{ value }">
                    <TagChip>{{ value }}</TagChip>
                </template>

                <template #cell-segments="{ value }">
                    <span :title="value">{{ value }}</span>
                </template>

                <template #cell-terms="{ value }">
                    <span :title="value">{{ value }}</span>
                </template>

                <template #empty>
                    <span data-test="no-vouchers">{{ __('No vouchers match this search or these filters.') }}</span>
                </template>
            </ListTable>
        </Panel>
    </CdpLayout>
</template>
