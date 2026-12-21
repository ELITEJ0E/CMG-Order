<script setup lang="ts">
import type { LedgerColumn, LedgerFilters, LedgerFilterValue, LedgerSort } from '@genie/ui/components/ledger-table';
import { Switch } from '@genie/ui/components/switch';
import { Link } from '@inertiajs/vue3';
import { IconPlus, IconRefresh } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import type { AutomationListFigures, AutomationListProps, AutomationListRow } from '@/automationPage';
import { useAutomationSwitch } from '@/automationPage';
import { roiText } from '@/campaignPage';
import { automationTimingText, triggerDescription, triggerLabel } from '@/campaigns';
import ConfirmAction from '@/components/campaigns/page/ConfirmAction.vue';
import { useShownColumns } from '@/components/list/columns';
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

/**
 * All Automations (CDP prototype v1.1 `auto-campaigns.html`; K8c): every Automation in one list card, tabs On and
 * Off, a search, filters in the column headers (`?trigger=` sets the Trigger's), Edit Columns, and the figures this
 * month, money in whole ringgit (v1.1 `F.m`); without the Mobile App no Voucher column (v1.1 `APP`); a switch on each row turns it off, asking first, or on. A row opens the Automation in its slide-in. Under the card, Not Set Up lists each
 * trigger with no Automation yet, to set one up on it.
 */
const props = defineProps<AutomationListProps>();

const dash = '—';
const STATES = ['on', 'off'] as const;
type State = (typeof STATES)[number];

const stateOf = (row: AutomationListRow): State => (row.active ? 'on' : 'off');
const stateLabel = (state: State): string => (state === 'on' ? __('On') : __('Off'));
const figuresOf = (row: AutomationListRow): AutomationListFigures | null => props.figures.byAutomation?.[row.id] ?? null;
const timingOf = (row: AutomationListRow): string => automationTimingText(row.trigger, row.timing, row.timingValue);
const channelsOf = (row: AutomationListRow): string => row.channels.map(sendChannelLabel).join(', ');
const hrefOf = (row: AutomationListRow): string => `/automations/${row.id}`;
const voucherOf = (row: AutomationListRow): string => row.voucher ?? __('Message only');
const ringgit = (sen: number): string => formatMoneyWhole(sen, 'MYR');

/** A column, the Edit Columns section it is listed under, and the value it sorts by. */
type AutomationColumn = LedgerColumn<AutomationListRow> & { section: string; sortBy: (row: AutomationListRow) => string | number | null };

const columns = computed<AutomationColumn[]>(() => {
    const automation = __('Automation');
    const how = __('Who and how');
    const results = __('Results');
    const money = __('Cost and Return');
    const figure = (key: string, label: string, section: string, sortBy: (row: AutomationListRow) => number | null, format: (value: number) => string, width = 130): AutomationColumn => ({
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
    const options = (values: string[]) => [...new Set(values)].map((value) => ({ value, label: value }));
    const channels = [...new Set(props.automations.flatMap((row) => row.channels))].map((channel) => ({ value: channel, label: sendChannelLabel(channel) }));

    return [
        { key: 'name', label: __('Automation'), section: '', width: 240, sortable: true, sortBy: (row) => row.name.toLowerCase(), value: (row) => row.name },
        {
            key: 'status',
            label: __('Status'),
            section: automation,
            width: 100,
            sortable: true,
            filter: { kind: 'oneOf', options: STATES.map((state) => ({ value: state, label: stateLabel(state) })) },
            sortBy: (row) => STATES.indexOf(stateOf(row)),
            value: (row) => stateLabel(stateOf(row)),
        },
        {
            key: 'trigger',
            label: __('Trigger'),
            section: automation,
            width: 200,
            sortable: true,
            filter: { kind: 'oneOf', options: props.automations.map((row) => ({ value: row.trigger, label: triggerLabel(row.trigger) })) },
            sortBy: (row) => triggerLabel(row.trigger),
            value: (row) => triggerLabel(row.trigger),
        },
        {
            key: 'timing',
            label: __('Timing'),
            section: automation,
            width: 210,
            sortable: true,
            filter: { kind: 'oneOf', options: options(props.automations.map(timingOf)) },
            sortBy: timingOf,
            value: timingOf,
        },
        // Without the Mobile App there are no Vouchers (v1.1 `APP`).
        ...(props.can.mobileApp
            ? [
                  {
                      key: 'voucher',
                      label: __('Voucher'),
                      section: how,
                      width: 180,
                      sortable: true,
                      filter: { kind: 'oneOf' as const, options: options(props.automations.map(voucherOf)).sort((a, b) => a.label.localeCompare(b.label)) },
                      sortBy: (row: AutomationListRow) => row.voucher?.toLowerCase() ?? null,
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
            sortBy: (row) => channelsOf(row) || null,
            value: (row) => channelsOf(row) || dash,
        },
        { ...figure('sent', __('Sent This Month'), results, (row) => figuresOf(row)?.sent ?? null, formatNumber, 140), tip: __('Messages that went out this month, on any channel.') },
        { ...figure('rate', __('Response Rate'), results, (row) => figuresOf(row)?.rate ?? null, formatShare), tip: __('Members who ordered within 14 days of a message, out of those sent it.') },
        { ...figure('sales', __('Attributable Sales'), money, (row) => figuresOf(row)?.sales ?? null, ringgit, 150), tip: __('Order value before discount within 14 days of a message, including organic repeat orders.') },
        { ...figure('cost', __('Total Cost'), money, (row) => figuresOf(row)?.cost ?? null, ringgit), tip: props.can.mobileApp ? __('Messaging and voucher discounts this month.') : __('What it cost this month.') },
        { ...figure('roi', __('Overall ROI'), money, (row) => figuresOf(row)?.roi ?? null, (roi) => roiText(roi).money), tip: __('Attributable sales minus total cost, for every RM 1 of cost.') },
        // Turning one off or on is staff's with campaigns.manage.
        ...(props.can.manage ? [{ key: 'switch', label: __('On or Off'), section: automation, width: 100, sortBy: () => null, value: (row: AutomationListRow) => stateLabel(stateOf(row)) }] : []),
    ];
});

/** The Automation's name is always shown, and the switch: Edit Columns lists the others. */
const pickable = computed(() => columns.value.filter((column) => column.key !== 'name' && column.key !== 'switch'));
const DEFAULTS = ['status', 'trigger', 'timing', 'sent', 'rate', 'sales', 'cost', 'roi'];

/** The columns shown, kept per browser. */
const picked = useShownColumns('cdp.automations.columns', { known: pickable.value.map((column) => column.key), defaults: DEFAULTS });
const visible = computed(() => ['name', ...picked.value, 'switch']);

const tab = ref<'all' | State>('all');
const search = ref('');
// An Automation page's Trigger opens the list filtered by it (`?trigger=`).
const linked = new URLSearchParams(window.location.search).get('trigger');
const filters = ref<LedgerFilters>(linked && props.automations.some((row) => row.trigger === linked) ? { trigger: { oneOf: [linked] } } : {});
const sort = ref<LedgerSort>({ key: 'status', descending: false });

const filtered = computed(() => search.value.trim() !== '' || Object.keys(filters.value).length > 0);

/** The Automations the search and the column filters leave, before the tab: what each tab counts. */
const matching = computed(() => {
    const words = search.value.trim().toLowerCase();
    const oneOf = (key: string): string[] => filters.value[key]?.oneOf ?? [];

    return props.automations
        .filter((row) => words === '' || [row.name, triggerLabel(row.trigger), timingOf(row), row.voucher ?? '', channelsOf(row)].join(' ').toLowerCase().includes(words))
        .filter((row) => oneOf('status').length === 0 || oneOf('status').includes(stateOf(row)))
        .filter((row) => oneOf('trigger').length === 0 || oneOf('trigger').includes(row.trigger))
        .filter((row) => oneOf('timing').length === 0 || oneOf('timing').includes(timingOf(row)))
        .filter((row) => oneOf('voucher').length === 0 || oneOf('voucher').includes(voucherOf(row)))
        .filter((row) => oneOf('channels').length === 0 || row.channels.some((channel) => oneOf('channels').includes(channel)));
});

const tabs = computed((): ListTab[] => [
    { key: 'all', label: __('All'), count: matching.value.length },
    ...STATES.map((state) => ({ key: state, label: stateLabel(state), count: matching.value.filter((row) => stateOf(row) === state).length })),
]);

const rows = computed(() => {
    const column = columns.value.find((one) => one.key === sort.value.key) ?? columns.value[0];
    const direction = sort.value.descending ? -1 : 1;

    return matching.value
        .filter((row) => tab.value === 'all' || stateOf(row) === tab.value)
        .sort((a, b) => {
            const left = column.sortBy(a);
            const right = column.sortBy(b);

            // An Automation with nothing to sort by goes last whichever way, then by name.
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
        ? __('Always-on messages, sent to each member when something happens. Their figures cannot be read right now.')
        : props.figures.asOf
          ? __('Always-on messages, sent to each member when something happens. Figures are for this month, as of :date.', { date: formatDate(props.figures.asOf) })
          : __('Always-on messages, sent to each member when something happens. Figures are for this month.'),
);

// ---- On and Off: turning off asks first; turning on does not. The server toasts either with Undo.

const { ask, busy, asking, turnOff, confirm, turnOn } = useAutomationSwitch();

function flip(row: AutomationListRow, on: boolean): void {
    if (on) {
        turnOn(row.id);
    } else {
        turnOff({ id: row.id, name: row.name, voucher: row.voucher !== null });
    }
}
</script>

<template>
    <CdpLayout :title="__('All Automations')">
        <EmptyCard
            v-if="automations.length === 0"
            :title="__('No automations yet')"
            :line="__('Automatically message each member when they trigger an event.')"
            :action="can.add ? { label: __('Add Automation'), href: '/automations/build' } : undefined"
            data-test="automations-empty"
        />

        <Panel v-else :title="__('All Automations')" :description="caption" panel-class="list-card" data-test="automations-card">
            <template #actions>
                <Link v-if="can.add" href="/automations/build" class="page-btn" data-test="add-automation"><IconPlus aria-hidden="true" />{{ __('Add Automation') }}</Link>
            </template>

            <ListTabs v-model="tab" :tabs="tabs" :label="__('Status')" data-test="automation-tabs" />

            <ListBar v-model:search="search" :placeholder="__('Search automations')" :count="__('Showing :shown of :total automations', { shown: formatNumber(rows.length), total: formatNumber(automations.length) })" :filtered="filtered" @clear="clear">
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
                    <RecordLink :href="hrefOf(row)" :name="row.name" class="seg-name" :data-test="`automation-${row.id}`">
                        <span class="id-tile id-tile--auto" aria-hidden="true"><IconRefresh /></span>
                        <b>{{ value }}</b>
                    </RecordLink>
                </template>

                <template #cell-status="{ row, value }">
                    <span class="status-chip" :class="{ 'status-chip--good': row.active }" :data-test="`automation-status-${row.id}`">{{ value }}</span>
                </template>

                <template #cell-voucher="{ row, value }">
                    <span :class="{ 'text-(--ink3)': !row.voucher }">{{ value }}</span>
                </template>

                <template #cell-switch="{ row }">
                    <Switch
                        :model-value="row.active"
                        :disabled="busy"
                        :aria-label="row.active ? __('Turn off :name', { name: row.name }) : __('Turn on :name', { name: row.name })"
                        :data-test="`automation-switch-${row.id}`"
                        @update:model-value="(on: boolean) => flip(row, on)"
                    />
                </template>

                <template #empty>
                    <span data-test="no-automations">{{ __('No automations match this search or these filters.') }}</span>
                </template>
            </ListTable>
        </Panel>

        <!-- The triggers with no Automation yet, each to set one up on. -->
        <Panel v-if="notSetUp.length" :title="__('Not Set Up')" panel-class="list-card" data-test="not-set-up">
            <template #title-end>
                <span class="tchip" data-test="not-set-up-count">{{ formatNumber(notSetUp.length) }}</span>
            </template>
            <div class="data-tbl-wrap">
                <table class="data-tbl data-tbl--list">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Trigger') }}</th>
                            <th scope="col">{{ __('What Starts It') }}</th>
                            <th v-if="can.manage" scope="col" class="r"><span class="sr-only">{{ __('Set Up') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="trigger in notSetUp" :key="trigger" :data-test="`not-set-up-${trigger}`">
                            <td class="font-semibold">{{ triggerLabel(trigger) }}</td>
                            <td class="text-(--ink2)">{{ triggerDescription(trigger) }}</td>
                            <td v-if="can.manage" class="r">
                                <Link :href="`/automations/build?trigger=${trigger}`" class="page-btn page-btn--sec page-btn--sm" :data-test="`set-up-${trigger}`">{{ __('Set Up') }}</Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Panel>

        <ConfirmAction
            v-if="ask"
            :open="asking !== null"
            :title="ask.title"
            :description="ask.description"
            :keep="__('Keep On')"
            :action="__('Turn Off')"
            :busy="busy"
            test-id="turn-off"
            @update:open="(value) => !value && (asking = null)"
            @confirm="confirm"
        />
    </CdpLayout>
</template>
