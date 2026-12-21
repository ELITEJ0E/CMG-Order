<script setup lang="ts">
import type { LedgerColumn, LedgerFilters, LedgerFilterValue, LedgerSort } from '@genie/ui/components/ledger-table';
import { Link, usePoll } from '@inertiajs/vue3';
import { IconDownload, IconPlus } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import ListBar from '@/components/list/ListBar.vue';
import ListTable from '@/components/list/ListTable.vue';
import EmptyCard from '@/components/page/EmptyCard.vue';
import PageBar from '@/components/page/PageBar.vue';
import Panel from '@/components/page/Panel.vue';
import TagChip from '@/components/page/TagChip.vue';
import { __, formatDateTime, formatNumber } from '@/i18n';
import { importIsRunning, importKindLabel, importStatusLabel, importStatusTone } from '@/imports';
import CdpLayout from '@/layouts/CdpLayout.vue';
import type { ImportKind, MemberImportRow } from '@/types/cdp';

/**
 * Import Members (CDP hi-fi v1.0 `import.html`, HITL 60): Import History, every import started, latest first, on the
 * shared list engine: a search, Type to filter, sortable columns. The prototype's rows are finished imports; here an
 * import runs in the background, so a Status column says where it is (and why one was refused or failed), the list
 * refreshes while one runs, and Held Back links to the rows it held, to fix and import again.
 */
const props = defineProps<{ imports: MemberImportRow[] }>();

const dash = '—';

/** A column and the value it sorts by. */
type ImportColumn = LedgerColumn<MemberImportRow> & { sortBy: (row: MemberImportRow) => string | number };

const running = (row: MemberImportRow): boolean => importIsRunning(row.status);

const columns = computed<ImportColumn[]>(() => {
    const count = (key: string, label: string, sortBy: (row: MemberImportRow) => number, shown: (row: MemberImportRow) => boolean): ImportColumn => ({
        key, label, width: 110, align: 'end', sortable: true, sortFirst: 'desc', sortBy, value: (row) => (shown(row) ? formatNumber(sortBy(row)) : dash),
    });
    // A row's counts are known once its file has been read; Imported and Held Back once it has been applied.
    const read = (row: MemberImportRow): boolean => row.status !== 'queued' && row.status !== 'failed';
    const applied = (row: MemberImportRow): boolean => row.status === 'done' || row.status === 'importing';

    return [
        { key: 'when', label: __('When'), width: 170, sortable: true, sortFirst: 'desc', sortBy: (row) => row.startedAt, value: (row) => formatDateTime(row.startedAt) },
        {
            key: 'type',
            label: __('Type'),
            width: 220,
            sortable: true,
            filter: { kind: 'oneOf', options: (['profiles', 'balances'] as ImportKind[]).map((kind) => ({ value: kind, label: importKindLabel(kind) })) },
            sortBy: (row) => importKindLabel(row.kind),
            value: (row) => importKindLabel(row.kind),
        },
        { key: 'file', label: __('File'), width: 240, sortable: true, sortBy: (row) => row.fileName.toLowerCase(), value: (row) => row.fileName },
        { key: 'rows', label: __('Rows'), width: 100, align: 'end', sortable: true, sortFirst: 'desc', sortBy: (row) => row.rows, value: (row) => formatNumber(row.rows) },
        count('taken', __('Imported'), (row) => row.taken, applied),
        count('held', __('Held Back'), (row) => row.held, read),
        { key: 'status', label: __('Status'), width: 120, sortable: true, sortBy: (row) => importStatusLabel(row.status), value: (row) => importStatusLabel(row.status) },
        { key: 'by', label: __('By'), width: 160, sortable: true, sortBy: (row) => (row.by ?? '').toLowerCase(), value: (row) => row.by ?? dash },
    ];
});

const visible = computed(() => columns.value.map((column) => column.key));

/** The prototype's sort: the latest first. */
const search = ref('');
const filters = ref<LedgerFilters>({});
const sort = ref<LedgerSort>({ key: 'when', descending: true });

const filtered = computed(() => search.value.trim() !== '' || Object.keys(filters.value).length > 0);

const rows = computed(() => {
    const words = search.value.trim().toLowerCase();
    const kinds = filters.value.type?.oneOf ?? [];
    const column = columns.value.find((one) => one.key === sort.value.key) ?? columns.value[0];
    const direction = sort.value.descending ? -1 : 1;

    return props.imports
        .filter((row) => words === '' || [row.fileName, importKindLabel(row.kind), row.by ?? ''].join(' ').toLowerCase().includes(words))
        .filter((row) => kinds.length === 0 || kinds.includes(row.kind))
        .sort((a, b) => {
            const left = column.sortBy(a);
            const right = column.sortBy(b);

            return (left < right ? -1 : left > right ? 1 : 0) * direction || b.id - a.id;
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

/** A refused or failed import says why; a done balances import, the points it credited. */
function statusTitle(row: MemberImportRow): string | undefined {
    if (row.failure !== null) {
        return row.failure;
    }

    if (row.status === 'done' && row.kind === 'balances') {
        return __(':points points credited', { points: formatNumber(row.points) });
    }

    if (row.status === 'done' && row.kind === 'profiles') {
        return __(':created new Members, :matched already on file', { created: formatNumber(row.createdMembers), matched: formatNumber(row.matchedMembers) });
    }

    return undefined;
}

// The list refreshes while an import runs.
const { start, stop } = usePoll(3000, { only: ['imports'] }, { autoStart: false });

watch(
    () => props.imports.some(running),
    (any) => (any ? start() : stop()),
    { immediate: true },
);
</script>

<template>
    <CdpLayout :title="__('Import Members')">
        <PageBar :scope="__('Members, consent and opening points from a previous system')">
            <Link href="/members/imports/create" class="page-btn" data-test="new-import"><IconPlus aria-hidden="true" />{{ __('Add Import') }}</Link>
        </PageBar>

        <EmptyCard
            v-if="imports.length === 0"
            :title="__('No imports yet')"
            :line="__('Import the members, their consent and their points balances from the system you used before.')"
            :action="{ label: __('Add Import'), href: '/members/imports/create' }"
            data-test="imports-empty"
        />

        <Panel v-else :title="__('Import History')" panel-class="list-card" data-test="imports-card">

            <ListBar v-model:search="search" :placeholder="__('Search imports')" :count="__('Showing :shown of :total imports', { shown: formatNumber(rows.length), total: formatNumber(imports.length) })" :filtered="filtered" @clear="clear" />

            <ListTable
                :columns="columns"
                :visible="visible"
                :rows="rows"
                :row-key="(row) => row.id"
                :sort="sort"
                :filters="filters"
                @sort="(next: LedgerSort) => (sort = next)"
                @filter="filterBy"
            >
                <template #cell-when="{ value }">
                    <span class="whitespace-nowrap">{{ value }}</span>
                </template>

                <template #cell-type="{ value }">
                    <TagChip>{{ value }}</TagChip>
                </template>

                <template #cell-file="{ row, value }">
                    <span class="text-(--ink2)" :title="value" :data-test="`import-${row.id}-file`">{{ value }}</span>
                </template>

                <!-- Rows whose join_outlet named no outlet the CDP knows are imported, at no outlet, and counted here (HITL 60). -->
                <template #cell-taken="{ row, value }">
                    <span :data-test="`import-${row.id}-taken`">{{ value }}</span>
                    <span
                        v-if="row.unknownOutlets > 0"
                        class="imp-sub"
                        :title="__('The join_outlet named an outlet the CDP doesn\'t know, so these Members are at no outlet.')"
                        :data-test="`import-${row.id}-unknown-outlets`"
                    >
                        {{ row.unknownOutlets === 1 ? __('1 at no outlet') : __(':count at no outlet', { count: formatNumber(row.unknownOutlets) }) }}
                    </span>
                </template>

                <!-- Held rows come back as a file, with each row's line and reason, while they are kept (30 days). -->
                <template #cell-held="{ row, value }">
                    <a
                        v-if="row.heldFile && row.held > 0"
                        :href="`/members/imports/${row.id}/held`"
                        class="imp-held"
                        :title="__('Download the rows held back, with the reason for each')"
                        :data-test="`import-${row.id}-held`"
                    >
                        <IconDownload :size="14" aria-hidden="true" />{{ value }}
                    </a>
                    <span v-else :data-test="`import-${row.id}-held`">{{ value }}</span>
                </template>

                <template #cell-status="{ row, value }">
                    <span class="status-chip" :class="importStatusTone(row.status)" :title="statusTitle(row)" :data-test="`import-${row.id}-status`">{{ value }}</span>
                </template>

                <template #cell-by="{ value }">
                    <span class="text-(--ink2)">{{ value }}</span>
                </template>

                <template #empty>
                    <span data-test="no-imports">{{ __('No imports match this search or these filters.') }}</span>
                </template>
            </ListTable>

            <!-- A refused or failed import's reason, in full: a tooltip alone hides why nothing was imported. -->
            <ul v-if="rows.some((row) => row.failure !== null)" class="imp-failures" data-test="import-failures">
                <li v-for="row in rows.filter((one) => one.failure !== null)" :key="row.id">
                    <b>{{ row.fileName }}</b> {{ row.failure }}
                </li>
            </ul>
        </Panel>
    </CdpLayout>
</template>
