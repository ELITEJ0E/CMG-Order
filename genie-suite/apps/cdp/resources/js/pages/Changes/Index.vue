<script setup lang="ts">
import type { LedgerColumn, LedgerFilters, LedgerFilterValue, LedgerPage, LedgerSort } from '@genie/ui/components/ledger-table';
import { Link, router } from '@inertiajs/vue3';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import { changeAreaLabel, changeFields, changeSummary } from '@/changes';
import ListBar from '@/components/list/ListBar.vue';
import ListTable from '@/components/list/ListTable.vue';
import ListTabs from '@/components/list/ListTabs.vue';
import RecordLink from '@/components/list/RecordLink.vue';
import EmptyCard from '@/components/page/EmptyCard.vue';
import Panel from '@/components/page/Panel.vue';
import { __, formatDate, formatDateTime, formatNumber } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { recordOf } from '@/records';
import type { ChangeArea, ChangeNames, ChangeRow } from '@/types/cdp';

/**
 * The Change Log (CDP hi-fi v1.0 `changelog.html`, HITL 64): who changed what in the CDP's settings and offers, and
 * when, latest first, on the list engine: the areas as tabs, a search, a filter on When and on Who. A click on a row
 * chooses it, and Change Details under the list shows each field it changed, before and after, when it applies from
 * and who made it, with a way to its record; the first row is chosen to begin with, as the prototype's. Read-only.
 * The log is read a page at a time, so the list's search, filters, sort and page are its URL.
 */
type Query = { area: ChangeArea | null; q: string; who: number[]; from: string | null; to: string | null; sort: string | null; page: number };

const props = defineProps<{
    tabs: { key: 'all' | ChangeArea; count: number }[];
    list: { rows: ChangeRow[]; page: LedgerPage };
    names: ChangeNames;
    /** Everyone who has made a change. */
    staff: { value: string; label: string }[];
    query: Query;
}>();

const dash = '—';

const columns = computed<LedgerColumn<ChangeRow>[]>(() => [
    { key: 'when', label: __('When'), width: 170, sortable: true, sortFirst: 'desc', filter: { kind: 'dates' }, value: (row) => formatDateTime(row.when), describe: describeDays },
    { key: 'area', label: __('Area'), width: 170, value: (row) => changeAreaLabel(row.area) },
    { key: 'change', label: __('Change'), value: (row) => changeSummary(row, props.names) },
    { key: 'who', label: __('Who'), width: 180, filter: { kind: 'oneOf', options: props.staff }, value: (row) => row.by ?? __('A removed user') },
]);

const visible = ['when', 'area', 'change', 'who'];

const sort = computed<LedgerSort>(() => ({ key: 'when', descending: props.query.sort !== 'when' }));

const filters = computed<LedgerFilters>(() => {
    const now: LedgerFilters = {};

    if (props.query.who.length > 0) {
        now.who = { oneOf: props.query.who.map(String) };
    }

    if (props.query.from || props.query.to) {
        now.when = { ...(props.query.from ? { from: props.query.from } : {}), ...(props.query.to ? { to: props.query.to } : {}) };
    }

    return now;
});

const filtered = computed(() => props.query.q !== '' || Object.keys(filters.value).length > 0);

function describeDays(value: LedgerFilterValue): string {
    if (value.from && value.to) {
        return __(':from to :to', { from: formatDate(value.from), to: formatDate(value.to) });
    }

    return value.from ? __('From :day', { day: formatDate(value.from) }) : __('Until :day', { day: formatDate(value.to ?? '') });
}

/** The list as the URL asks for it, with some of it changed. Any change but the page goes back to page 1. */
function visit(change: Partial<Query>): void {
    const next = { ...props.query, page: 1, ...change };

    router.get(
        '/change-log',
        {
            ...(next.area ? { area: next.area } : {}),
            ...(next.q ? { q: next.q } : {}),
            ...(next.who.length > 0 ? { who: next.who.join(',') } : {}),
            ...(next.from ? { from: next.from } : {}),
            ...(next.to ? { to: next.to } : {}),
            ...(next.sort ? { sort: next.sort } : {}),
            ...(next.page > 1 ? { page: next.page } : {}),
        },
        { preserveState: true, preserveScroll: true },
    );
}

function filterBy(key: string, value: LedgerFilterValue | null): void {
    if (key === 'who') {
        visit({ who: (value?.oneOf ?? []).map(Number) });
    } else if (key === 'when') {
        visit({ from: value?.from ?? null, to: value?.to ?? null });
    }
}

const tab = computed(() => props.query.area ?? 'all');
const tabs = computed(() => props.tabs.map((one) => ({ key: one.key, count: one.count, label: one.key === 'all' ? __('All') : changeAreaLabel(one.key) })));

/** Every change in the log, for the empty card: the All tab counts within the search and filters. */
const nothingLogged = computed(() => props.tabs.length === 1 && !filtered.value && props.list.page.total === 0);

// The chosen change: the first of the page to begin with, and again when the page's rows change without it.
const chosenId = ref<number | null>(props.list.rows[0]?.id ?? null);
const chosen = computed(() => props.list.rows.find((row) => row.id === chosenId.value) ?? null);
const details = useTemplateRef<HTMLElement>('details');

watch(
    () => props.list.rows,
    (rows) => {
        if (!rows.some((row) => row.id === chosenId.value)) {
            chosenId.value = rows[0]?.id ?? null;
        }
    },
);

/** Chooses a change; Change Details, when below the screen, scrolls up into view. */
async function choose(row: ChangeRow): Promise<void> {
    chosenId.value = row.id;
    await nextTick();

    const card = details.value;

    if (card && card.getBoundingClientRect().top > window.innerHeight - 120) {
        card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
}

const fields = computed(() => (chosen.value ? changeFields(chosen.value, props.names) : []));
</script>

<template>
    <CdpLayout :title="__('Change Log')">
        <EmptyCard
            v-if="nothingLogged"
            :title="__('No changes yet')"
            :line="__('Each change staff make to the CDP\'s settings and offers is listed here, with who made it and when.')"
            data-test="changes-empty"
        />

        <template v-else>
            <Panel :title="__('Change Log')" panel-class="list-card" data-test="changes-card">

                <ListTabs :model-value="tab" :tabs="tabs" :label="__('Areas')" data-test="change-tabs" @update:model-value="(key: string) => visit({ area: key === 'all' ? null : (key as ChangeArea) })" />

                <ListBar :search="query.q" @update:search="(q: string) => visit({ q })" :placeholder="__('Search a record or a person')" :count="__('Showing :shown of :total changes', { shown: formatNumber(list.page.total), total: formatNumber(tabs[0].count) })" :filtered="filtered" @clear="visit({ q: '', who: [], from: null, to: null })" />

                <ListTable
                    :columns="columns"
                    :visible="visible"
                    :rows="list.rows"
                    :row-key="(row) => row.id"
                    :selected-key="chosenId"
                    :sort="sort"
                    :filters="filters"
                    :page="list.page"
                    @select="choose"
                    @sort="(next: LedgerSort) => visit({ sort: next.descending ? null : 'when' })"
                    @filter="filterBy"
                    @page="(page: number) => visit({ page })"
                >
                    <template #cell-when="{ value }">
                        <span class="whitespace-nowrap">{{ value }}</span>
                    </template>

                    <template #cell-area="{ value }">
                        <span class="area-chip">{{ value }}</span>
                    </template>

                    <!-- The keyboard's way to choose a change. -->
                    <template #cell-change="{ row, value }">
                        <button type="button" class="cl-pick" :aria-pressed="row.id === chosenId" :data-test="`change-${row.id}`" @click="choose(row)">{{ value }}</button>
                    </template>

                    <template #cell-who="{ value }">
                        <span class="text-(--ink2)">{{ value }}</span>
                    </template>

                    <template #empty>
                        <span data-test="no-changes">{{ __('No changes match this search or these filters.') }}</span>
                    </template>
                </ListTable>
            </Panel>

            <!-- The prototype's diff inspector: Field, Before and After, then when it applies from and who made it. -->
            <div v-if="chosen" ref="details" aria-live="polite">
                <Panel :title="__('Change Details')" :description="`${changeAreaLabel(chosen.area)}, ${formatDateTime(chosen.when)}`" data-test="change-details">
                    <p class="cl-what">{{ changeSummary(chosen, names) }}</p>
                    <div class="diff-box" role="table" :aria-label="__('What changed')">
                        <div class="diff-row diff-row--head" role="row">
                            <div class="diff-k" role="columnheader">{{ __('Field') }}</div>
                            <div role="columnheader">{{ __('Before') }}</div>
                            <div role="columnheader">{{ __('After') }}</div>
                        </div>
                        <div v-for="field in fields" :key="field.field" class="diff-row" role="row" :data-test="`change-field-${field.field}`">
                            <div class="diff-k" role="rowheader">{{ field.label }}</div>
                            <div :class="{ 'diff-old': field.before !== dash }" role="cell">{{ field.before }}</div>
                            <div class="diff-new" role="cell">{{ field.after }}</div>
                        </div>
                        <div class="diff-row" role="row" data-test="change-applies">
                            <div class="diff-k" role="rowheader">{{ __('Applies from') }}</div>
                            <div class="diff-span" role="cell">{{ __(':day (By :who)', { day: formatDate(chosen.appliesFrom), who: chosen.by ?? __('A removed user') }) }}</div>
                        </div>
                    </div>

                    <template v-if="chosen.href">
                        <RecordLink v-if="recordOf(chosen.href)" :href="chosen.href" :name="chosen.subject?.name ?? undefined" class="page-btn page-btn--sec cl-open" data-test="change-open">
                            {{ __('Open the record') }}
                        </RecordLink>
                        <Link v-else :href="chosen.href" class="page-btn page-btn--sec cl-open" data-test="change-open">{{ __('Open the record') }}</Link>
                    </template>
                </Panel>
            </div>
        </template>
    </CdpLayout>
</template>
