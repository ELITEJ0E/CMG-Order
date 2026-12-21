<script setup lang="ts">
import type { LedgerColumn, LedgerFilters, LedgerFilterValue, LedgerSort } from '@genie/ui/components/ledger-table';
import { Link } from '@inertiajs/vue3';
import { IconPlus } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import { useShownColumns } from '@/components/list/columns';
import EditColumns from '@/components/list/EditColumns.vue';
import ListBar from '@/components/list/ListBar.vue';
import ListTable from '@/components/list/ListTable.vue';
import ListTabs from '@/components/list/ListTabs.vue';
import type { ListTab } from '@/components/list/ListTabs.vue';
import MessagingSetupTabs from '@/components/messaging/MessagingSetupTabs.vue';
import TemplatePeek from '@/components/messaging/TemplatePeek.vue';
import Panel from '@/components/page/Panel.vue';
import { __, formatDate, formatNumber } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { useBrand } from '@/messaging';
import type { Blank, TemplateRow, TemplateStatus } from '@/whatsapp';
import { plainText, templateCategoryLabel, templateFromLabel, templateStatusLabel, templateStatusTone } from '@/whatsapp';

/**
 * WhatsApp Templates, Messaging Setup's first tab (CDP prototype v1.1 `whatsapp-templates.html`, K4): every template
 * and where it stands with Meta, on the list standard. The card sits under the tab bar, its scope line the caption and
 * Add Template in its header. Tabs by status (All, the default, then Approved, Waiting, Rejected, Drafts), a search over
 * the name and the message, sortable columns (by Status at first, Approved first) and a filter on each list column
 * (W12); a row opens the template's peek, its name the template. A Campaign sends only an approved one.
 */
const props = defineProps<{ templates: TemplateRow[]; blanks: Blank[]; languages: { value: string; label: string }[] }>();

const brand = useBrand();
const languageNames = computed(() => Object.fromEntries(props.languages.map((language) => [language.value, language.label])));

const STATUS_ORDER: TemplateStatus[] = ['approved', 'waiting', 'rejected', 'draft'];

/** The languages the templates are in, for the Language filter (v1.1 lists the values the rows hold). */
const languageOptions = computed(() =>
    [...new Set(props.templates.map((row) => row.language))]
        .map((language) => ({ value: language, label: languageNames.value[language] ?? language }))
        .sort((a, b) => a.label.localeCompare(b.label)),
);

/** What a row's Note says: why Meta rejected it, or what is happening while Meta reviews. */
function note(row: TemplateRow): string {
    if (row.status === 'rejected') {
        return row.rejection ?? '';
    }

    if (row.status === 'waiting') {
        return row.live ? __('Campaigns send the approved version') : __('Meta usually reviews within 24 hours');
    }

    return '';
}

/** A column, the Edit Columns section it is listed under (v1.1's one, Template) and the value it sorts by. */
type TemplateColumn = LedgerColumn<TemplateRow> & { section: string; sortBy: (row: TemplateRow) => string | number };

const columns = computed<TemplateColumn[]>(() => {
    const section = __('Template');

    return [
        { key: 'name', label: __('Template'), section, minWidth: 220, sortable: true, sortBy: (row) => row.name.toLowerCase(), value: (row) => row.name },
        {
            key: 'status',
            label: __('Status'),
            section,
            width: 120,
            sortable: true,
            filter: { kind: 'oneOf', options: STATUS_ORDER.map((status) => ({ value: status, label: templateStatusLabel(status) })) },
            sortBy: (row) => STATUS_ORDER.indexOf(row.status),
            value: (row) => templateStatusLabel(row.status),
        },
        {
            key: 'category',
            label: __('Category'),
            section,
            width: 120,
            sortable: true,
            filter: { kind: 'oneOf', options: [{ value: 'marketing', label: __('Marketing') }, { value: 'utility', label: __('Utility') }] },
            sortBy: (row) => row.category,
            value: (row) => templateCategoryLabel(row.category),
        },
        {
            key: 'from',
            label: __('From'),
            section,
            width: 140,
            sortable: true,
            filter: { kind: 'oneOf', options: [{ value: 'starter', label: __('Beely starter') }, { value: 'tenant', label: brand.value }] },
            sortBy: (row) => templateFromLabel(row.from, brand.value),
            value: (row) => templateFromLabel(row.from, brand.value),
        },
        {
            key: 'language',
            label: __('Language'),
            section,
            width: 150,
            sortable: true,
            filter: { kind: 'oneOf', options: languageOptions.value },
            sortBy: (row) => languageNames.value[row.language] ?? row.language,
            value: (row) => languageNames.value[row.language] ?? row.language,
        },
        { key: 'updated', label: __('Updated'), section, width: 120, sortable: true, sortFirst: 'desc', sortBy: (row) => row.updatedOn, value: (row) => formatDate(row.updatedOn) },
        { key: 'note', label: __('Note'), section, width: 240, sortable: false, sortBy: () => 0, value: note },
    ];
});

/** Every column but the Template, which the list always shows; all shown at first, as v1.1's. */
const pickable = computed(() => columns.value.filter((column) => column.key !== 'name'));
const DEFAULTS = ['status', 'category', 'from', 'language', 'updated', 'note'];
const picked = useShownColumns('cdp.templates.columns', { known: pickable.value.map((column) => column.key), defaults: DEFAULTS });
const visible = computed(() => ['name', ...picked.value]);

const tab = ref<'all' | TemplateStatus>('all');
const search = ref('');
const filters = ref<LedgerFilters>({});
const sort = ref<LedgerSort>({ key: 'status', descending: false });

/** The templates the search and the column filters leave, before the tab: what each tab counts. */
const matching = computed(() => {
    const words = search.value.trim().toLowerCase();
    const categories = filters.value.category?.oneOf ?? [];
    const from = filters.value.from?.oneOf ?? [];
    const statuses = filters.value.status?.oneOf ?? [];
    const languages = filters.value.language?.oneOf ?? [];

    return props.templates
        .filter((row) => words === '' || row.name.toLowerCase().includes(words) || row.content.body.toLowerCase().includes(words))
        .filter((row) => categories.length === 0 || categories.includes(row.category))
        .filter((row) => from.length === 0 || from.includes(row.from))
        .filter((row) => statuses.length === 0 || statuses.includes(row.status))
        .filter((row) => languages.length === 0 || languages.includes(row.language));
});

const tabs = computed((): ListTab[] => {
    const count = (status: TemplateStatus): number => matching.value.filter((row) => row.status === status).length;

    return [
        { key: 'all', label: __('All'), count: matching.value.length },
        { key: 'approved', label: __('Approved'), count: count('approved') },
        { key: 'waiting', label: __('Waiting'), count: count('waiting') },
        { key: 'rejected', label: __('Rejected'), count: count('rejected') },
        { key: 'draft', label: __('Drafts'), count: count('draft') },
    ];
});

const rows = computed(() => {
    const column = columns.value.find((one) => one.key === sort.value.key) ?? columns.value[0];
    const direction = sort.value.descending ? -1 : 1;

    return matching.value
        .filter((row) => tab.value === 'all' || row.status === tab.value)
        .sort((a, b) => {
            const left = column.sortBy(a);
            const right = column.sortBy(b);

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

const filtered = computed(() => search.value.trim() !== '' || Object.keys(filters.value).length > 0);

function clear(): void {
    search.value = '';
    filters.value = {};
}

/** The template whose peek is open. */
const peekId = ref<number | null>(null);
const peeked = computed(() => props.templates.find((row) => row.id === peekId.value) ?? null);
const peekOpen = computed({
    get: () => peeked.value !== null,
    set: (open: boolean) => {
        if (!open) {
            peekId.value = null;
        }
    },
});
</script>

<template>
    <CdpLayout :title="__('Messaging Setup')">
        <MessagingSetupTabs />

        <Panel :title="__('WhatsApp Templates')" :description="__('Every WhatsApp message starts from a template Meta has approved.')" panel-class="list-card" data-test="templates-card">
            <template #actions>
                <Link href="/messaging/templates/create" class="page-btn page-btn--sm" data-test="add-template"><IconPlus aria-hidden="true" />{{ __('Add Template') }}</Link>
            </template>

            <ListTabs v-model="tab" :tabs="tabs" :label="__('Status')" data-test="template-tabs" />

            <ListBar v-model:search="search" :placeholder="__('Search templates')" :count="__('Showing :shown of :total templates', { shown: formatNumber(rows.length), total: formatNumber(templates.length) })" :filtered="filtered" @clear="clear">
                <EditColumns v-model="picked" :columns="pickable" :defaults="DEFAULTS" />
            </ListBar>

            <ListTable
                :columns="columns"
                :visible="visible"
                :rows="rows"
                :row-key="(row) => row.id"
                :selected-key="peekId"
                :sort="sort"
                :filters="filters"
                @sort="(next: LedgerSort) => (sort = next)"
                @filter="filterBy"
                @select="(row: TemplateRow) => (peekId = row.id)"
            >
                <template #cell-name="{ row }">
                    <div class="tpl-name">
                        <button type="button" class="tpl-open" :data-test="`template-${row.id}`" @click="peekId = row.id">{{ row.name }}</button>
                        <div class="tpl-body" :title="plainText(row.content.body)">{{ plainText(row.content.body) }}</div>
                    </div>
                </template>

                <template #cell-status="{ row, value }">
                    <span class="status-chip" :class="templateStatusTone(row.status)">{{ value }}</span>
                </template>

                <template #cell-category="{ row, value }">
                    <span class="tchip" :class="{ 'tchip--sky': row.category === 'utility' }">{{ value }}</span>
                </template>

                <template #cell-note="{ value }">
                    <span class="tpl-note" :title="value">{{ value }}</span>
                </template>

                <template #empty>
                    <span data-test="no-templates">{{ __('No templates match this search or these filters.') }}</span>
                </template>
            </ListTable>
        </Panel>

        <TemplatePeek v-model:open="peekOpen" :template="peeked" :blanks="blanks" :languages="languageNames" />
    </CdpLayout>
</template>
