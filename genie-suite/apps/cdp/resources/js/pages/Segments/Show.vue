<script setup lang="ts">
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@genie/ui/components/dropdown-menu';
import { useExportSection } from '@genie/ui/lib/page-export';
import { Link, router } from '@inertiajs/vue3';
import { IconAdjustmentsHorizontal, IconChartPie, IconDots, IconRefresh, IconSpeakerphone, IconTag, IconUsers } from '@tabler/icons-vue';
import { computed, ref, useTemplateRef } from 'vue';
import { sendName } from '@/campaignPage';
import { broadcastStatusLabel } from '@/campaigns';
import { changeOf } from '@/change';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import FigureTrendCard from '@/components/charts/FigureTrendCard.vue';
import type { TrendFigure } from '@/components/charts/FigureTrendCard.vue';
import RecordLink from '@/components/list/RecordLink.vue';
import Panel from '@/components/page/Panel.vue';
import RecordHead from '@/components/page/RecordHead.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import SegTabs from '@/components/page/SegTabs.vue';
import SortTh from '@/components/page/SortTh.vue';
import { useTableSort } from '@/components/page/tableSort';
import TagChip from '@/components/page/TagChip.vue';
import { figureCell, textCell } from '@/exportCells';
import { __, formatDate, formatDecimal, formatMoney, formatMoneyCompact, formatMoneyWhole, formatNumber, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { formatPhone } from '@/members';
import { comparisonLegend, withPeriod } from '@/periodScope';
import { openRecord } from '@/records';
import { conditionTokens, familyLabel, ruleText, salesChannelLabel, segmentStatus, segmentStatusLabel } from '@/segments';
import { countAxis, dayPoints } from '@/trend';
import type {
    AnalyticsBase,
    BroadcastStatus,
    SegmentBreakdownRow,
    SegmentCondition,
    SegmentFamily,
    SegmentFigure,
    SegmentRules,
    SegmentSampleMember,
    SegmentTrendData,
    SegmentUse,
} from '@/types/cdp';

/**
 * A Segment (CDP prototype v1.1 `segment.html`): its name with whether a Campaign or an Automation uses it, Use in a
 * Campaign, Edit Rule, and Duplicate, Archive and Restore under ⋯, and the links naming what it is (Family, Members,
 * Used In, Rule); then two tabs. Overview holds its rule as chips, its figures over the period as at each day
 * (Segment Trend), the Campaigns and Automation that use it, and who matches by tier or preferred order channel;
 * Members who matches on the facts' day, and how many of them can be messaged. The period drives Overview only, so its
 * picker shows there.
 */
const props = defineProps<
    AnalyticsBase & {
        segment: { id: number; name: string; description: string | null; prebuilt: boolean; archived: boolean; version: number; family: SegmentFamily | null };
        rules: SegmentRules;
        tab: 'overview' | 'members';
        /** Campaign sends not cancelled, the latest first, then the Automation whose trigger reaches its Members. */
        usedIn: SegmentUse[];
        /** The loyalty programme's Tiers now, lowest first. */
        tiers: { code: string; name: string }[];
        can: { viewPersonal: boolean; useInCampaign: boolean };
        /** Overview only, once the facts are built. */
        trend?: SegmentTrendData;
        breakdown?: { tier: SegmentBreakdownRow[]; channel: SegmentBreakdownRow[] };
        /** Members only: who matches, how many any channel reaches, and `rows` (null for staff who see counts only). */
        members?: { total: number; reachable: number; rows: SegmentSampleMember[] | null };
        /** Who matches on the facts' day, and their share of all the Tenant's Members, once the facts are built. */
        size?: { members: number; share: number | null };
    }
>();

const dash = '—';
const tierNames = computed(() => Object.fromEntries(props.tiers.map((tier) => [tier.code, tier.name])));
const readOnly = computed(() => props.segment.prebuilt || props.segment.archived);

// ---- The tabs ride in the URL; each asks the server for its own figures.

const tabs = computed(() => [
    { key: 'overview', label: __('Overview') },
    { key: 'members', label: __('Members') },
]);

function openTab(key: string): void {
    const url = new URL(window.location.href);

    if (key === 'overview') {
        url.searchParams.delete('tab');
    } else {
        url.searchParams.set('tab', key);
    }

    router.get(url.pathname + url.search, {}, { preserveState: true, preserveScroll: true, replace: true });
}

const facts = computed(() => !props.unavailable && props.period !== null && props.asOf !== null && props.firstOrderOn !== null);

// ---- The header.

const status = computed(() => {
    const key = segmentStatus(props.segment.archived, props.usedIn.length);

    return { label: segmentStatusLabel(key), tone: key === 'in_use' ? 'status-chip--good' : 'status-chip--muted' };
});

/** The builder on an unsaved copy (v1.1 `builder.html?dup=1`): nothing is saved until Save. */
function duplicate(): void {
    router.visit(`/segments/create?copy=${props.segment.id}`);
}

/** The Tenant's own Segments archive and restore here, beside Duplicate (our call: v1.1's menu holds Duplicate alone). */
const ownSegment = computed(() => !props.segment.prebuilt);

function archive(): void {
    router.post(`/segments/${props.segment.id}/archive`);
}

function restore(): void {
    router.post(`/segments/${props.segment.id}/restore`, {}, { preserveScroll: true });
}

const ruleHref = computed(() => `/segments/${props.segment.id}/edit`);

/** The rule in words, cut at 46 characters for its link (`segment.html`), whole on hover. */
const ruleWords = computed(() => (props.rules.all.length === 0 ? null : ruleText(props.rules, tierNames.value)));
const ruleShort = computed(() => (ruleWords.value !== null && ruleWords.value.length > 46 ? `${ruleWords.value.slice(0, 45)}…` : ruleWords.value));

/**
 * Used In's link: the one Campaign that sends to it, or how many, opening All Campaigns filtered by it; the Automation
 * that reaches its Members has its own.
 */
const usedCampaigns = computed(() => [...new Map(props.usedIn.filter((use) => use.kind === 'campaign').map((use) => [use.id, use.name])).entries()]);
const usedAutomations = computed(() => props.usedIn.filter((use) => use.kind === 'automation'));

// ---- The rule.

type Tokens = ReturnType<typeof conditionTokens>;

/** Each line of the rule as chips; a group's conditions each on a row of its own. */
const ruleLines = computed<Tokens[][]>(() =>
    props.rules.all.map((line) => ('any' in line ? line.any : [line as SegmentCondition]).map((condition) => conditionTokens(condition, tierNames.value))),
);

// ---- Segment Trend: several figures at once, each on its unit's scale; one against the period before (HITL 25).

const money = (sen: number): string => formatMoney(sen, 'MYR');
// Sales a Month and Room to Grow in whole ringgit, as v1.1's `fmt.m`; Average Order keeps its sen (`fmt.m2`).
const ringgit = (sen: number): string => formatMoneyWhole(sen, 'MYR');
const moneyAxis = (sen: number): string => formatMoneyCompact(sen, 'MYR');

const FIGURES: { key: SegmentFigure; label: () => string; format: (value: number) => string; axisLabel: (value: number) => string; unit: string; tip: () => string }[] = [
    { key: 'members', label: () => __('Members'), format: formatNumber, axisLabel: countAxis, unit: 'count', tip: () => __('Members who matched the rule on the day') },
    { key: 'visitsPerMonth', label: () => __('Visits a Month'), format: (value) => formatDecimal(value, 1), axisLabel: (value) => formatDecimal(value, 2), unit: 'visits', tip: () => __('Visits a Member a month, over the 91 days to the day') },
    { key: 'spendPerVisit', label: () => __('Average Order'), format: money, axisLabel: moneyAxis, unit: 'order', tip: () => __('What a Visit paid, over the 91 days to the day') },
    {
        key: 'salesPerMonth',
        label: () => __('Sales a Month'),
        format: ringgit,
        axisLabel: moneyAxis,
        unit: 'money',
        tip: () => __('Estimated monthly sales from members in this segment (members × visits a month × average order).'),
    },
    {
        key: 'roomToGrow',
        label: () => __('Room to Grow'),
        format: ringgit,
        axisLabel: moneyAxis,
        unit: 'money',
        tip: () => __('Extra monthly sales if every member in this segment ordered once more a month (members × average order).'),
    },
];

/**
 * A figure has a tile when the Segment recorded it some day of the period; Members always has one. Without spend
 * (Dormant) the server sends none for the others, so only Members shows (`seg-history.js` `has`).
 */
const trendFigures = computed<TrendFigure[]>(() => {
    const trend = props.trend;

    return FIGURES.filter((figure) => figure.key === 'members' || (trend !== undefined && trend.series[figure.key].some((value) => value !== null))).map(
        (figure) => {
            const now = trend?.now?.[figure.key] ?? null;
            const before = trend?.before?.[figure.key] ?? null;

            return {
                key: figure.key,
                label: figure.label(),
                tip: figure.tip(),
                value: now === null ? dash : figure.format(now),
                change: changeOf(now, before),
                format: figure.format,
                axisLabel: figure.axisLabel,
                unit: figure.unit,
                series: trend?.series[figure.key] ?? [],
                previous: trend?.previous?.[figure.key] ?? null,
            };
        },
    );
});

const trendPoints = computed(() => dayPoints(props.trend?.days ?? []));

// ---- Used In.

function statusTone(status: BroadcastStatus): string {
    return { scheduled: 'status-chip--brand', sending: 'status-chip--brand', sent: 'status-chip--good', cancelled: 'status-chip--muted', failed: 'status-chip--bad' }[status];
}

/** Each row as `segment.html` draws it: a send by its name and day; an Automation each trigger, since it began. */
const usedRows = computed(() =>
    props.usedIn.map((use) =>
        use.kind === 'campaign'
            ? {
                  key: use.key,
                  kind: use.kind,
                  name: use.name,
                  href: `/campaigns/${use.id}`,
                  status: broadcastStatusLabel(use.status),
                  tone: statusTone(use.status),
                  send: sendName(use.send),
                  at: formatDate(use.at),
                  messaged: use.messaged === null ? dash : formatNumber(use.messaged),
                  messagedCount: use.messaged,
              }
            : {
                  key: use.key,
                  kind: use.kind,
                  name: use.name,
                  href: `/automations/${use.id}`,
                  status: use.status === 'on' ? __('On') : __('Off'),
                  tone: use.status === 'on' ? 'status-chip--good' : 'status-chip--muted',
                  send: __('Each trigger'),
                  at: use.at === null ? __('On each trigger') : __('Since :date', { date: formatDate(use.at) }),
                  messaged: formatNumber(use.messaged),
                  messagedCount: use.messaged,
              },
    ),
);

/** Messaged sorts from its header (v1.1 T12). */
const usedSort = useTableSort(() => usedRows.value, { messaged: (row) => row.messagedCount });

/** A row opens its page from anywhere on it, unless the click was on a link or text being selected. */
function openRow(href: string, event: MouseEvent): void {
    if ((event.target as HTMLElement).closest('a, button') || window.getSelection()?.toString()) {
        return;
    }

    openRecord(href, { opener: (event.currentTarget as HTMLElement).querySelector<HTMLElement>('a[href]') });
}

// ---- Breakdown: tiers in the programme's order, channels the most Members first.

type BreakdownBy = 'tier' | 'channel';
const breakdownBy = ref<BreakdownBy>('tier');
const breakdownOptions = computed(() => [
    { value: 'tier' as const, label: __('By Tier') },
    { value: 'channel' as const, label: __('By Preferred Order Channel') },
]);

const breakdownRows = computed(() => {
    const rows = [...(props.breakdown?.[breakdownBy.value] ?? [])];
    const total = rows.reduce((sum, row) => sum + row.members, 0);
    const order = props.tiers.map((tier) => tier.code);

    if (breakdownBy.value === 'tier') {
        const rank = (key: string | null): number => (key === null || !order.includes(key) ? order.length : order.indexOf(key));
        rows.sort((a, b) => rank(a.key) - rank(b.key));
    }

    return rows.map((row) => ({
        key: row.key ?? '',
        name:
            breakdownBy.value === 'tier'
                ? row.key === null
                    ? __('No tier')
                    : (tierNames.value[row.key] ?? row.key)
                : row.key === null
                  ? __('No orders yet')
                  : salesChannelLabel(row.key),
        members: formatNumber(row.members),
        share: total === 0 ? dash : formatShare(row.members / total),
        averageOrder: row.visits === 0 ? dash : formatMoney(Math.round(row.collected / row.visits), 'MYR'),
        count: row.members,
        ratio: total === 0 ? null : row.members / total,
        average: row.visits === 0 ? null : row.collected / row.visits,
    }));
});

/** Members, Share and Average Order sort from their headers (v1.1 T12); the tiers' own order until then. */
const breakdownSort = useTableSort(() => breakdownRows.value, { members: (row) => row.count, share: (row) => row.ratio, averageOrder: (row) => row.average });

const usedTable = useTemplateRef<HTMLElement>('usedTable');
const breakdownTable = useTemplateRef<HTMLElement>('breakdownTable');

// The page's Excel export: Used In and the Breakdown as sorted, each a sheet (the trend card gives its own).
useExportSection(
    () => ({
        columns: [__('Campaign'), __('Type'), __('Status'), __('Broadcast'), __('Sent'), __('Messaged')],
        rows: usedSort.rows.value.map((use) => [
            textCell(use.name),
            textCell(use.kind === 'campaign' ? __('Campaign') : __('Automation')),
            textCell(use.status),
            textCell(use.send),
            textCell(use.at),
            figureCell(use.messaged),
        ]),
    }),
    () => usedTable.value,
);
useExportSection(
    () => ({
        columns: [breakdownBy.value === 'tier' ? __('Tier') : __('Preferred Order Channel'), __('Members'), __('Share'), __('Average Order')],
        rows: breakdownSort.rows.value.map((row) => [textCell(row.name), figureCell(row.members), figureCell(row.share), figureCell(row.averageOrder)]),
    }),
    () => breakdownTable.value,
);

// ---- Members.

/** Days from a Member's last Visit to the facts' date. */
function daysQuiet(on: string | null): number | null {
    return on === null || props.asOf === null ? null : Math.round((Date.parse(props.asOf) - Date.parse(on)) / 86_400_000);
}

/** "42d": days from the Member's last Visit to the facts' date, as v1.1's Last Seen (`segment.html`); "0d" that day. */
function lastSeen(on: string | null): string {
    if (on === null) {
        return __('Never visited');
    }

    const days = daysQuiet(on);

    return days === null ? formatDate(on) : __(':daysd', { days: formatNumber(Math.max(0, days)) });
}

/** Last Seen, Visits and Lifetime Spend sort from their headers (v1.1 T12); Last Seen by days quiet, the longest first. */
const memberSort = useTableSort(() => props.members?.rows ?? [], { lastSeen: (member) => daysQuiet(member.lastVisitOn), visits: (member) => member.visits, spend: (member) => member.spend });

const membersCaption = computed(() => {
    if (!props.members || props.asOf === null) {
        return '';
    }

    const asOf = formatDate(props.asOf);

    if (props.members.total === 0) {
        return __('No members match this rule, as at :date', { date: asOf });
    }

    // How many can be messaged (`segment.html`): any channel reaches them, as the builder's Can Be Messaged.
    const reach = formatNumber(props.members.reachable);

    return props.members.rows === null
        ? __(':total members match the rule (:reach can be messaged), as at :date', { total: formatNumber(props.members.total), reach, date: asOf })
        : __('Showing :shown of :total members who match the rule (:reach can be messaged), as at :date', {
              shown: formatNumber(props.members.rows.length),
              total: formatNumber(props.members.total),
              reach,
              date: asOf,
          });
});
</script>

<template>
    <CdpLayout :title="__('Segment')" back-href="/segments/library" :trail="{ list: __('All Segments'), href: '/segments/library', kind: __('Segment'), tile: 'seg', icon: IconChartPie, name: segment.name }">
        <!-- What it is (`segment.html` `entityLinks`): its family, who is in it, what uses it, its rule. -->
        <RecordHead :name="segment.name" kind="seg" :icon="IconChartPie" name-test="segment-name">
            <template #chips>
                <span class="status-chip" :class="status.tone" data-test="segment-status">{{ status.label }}</span>
            </template>
            <template v-if="segment.description" #caption>
                <p data-test="segment-description">{{ segment.description }}</p>
            </template>
            <template #actions>
                <Link v-if="can.useInCampaign" :href="`/campaigns/create?segment=${segment.id}`" class="page-btn" data-test="use-in-campaign">{{ __('Use in a Campaign') }}</Link>
                <Link :href="ruleHref" class="page-btn page-btn--sec" data-test="edit-rule">{{ readOnly ? __('View Rule') : __('Edit Rule') }}</Link>
                <DropdownMenu :modal="false">
                    <DropdownMenuTrigger as-child>
                        <button type="button" class="page-btn page-btn--sec page-btn--icon" :aria-label="__('More actions')" data-test="segment-more"><IconDots /></button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="min-w-44">
                        <DropdownMenuItem data-test="duplicate-segment" @select="duplicate">{{ __('Duplicate') }}</DropdownMenuItem>
                        <DropdownMenuItem v-if="ownSegment && !segment.archived" data-test="archive-segment" @select="archive">{{ __('Archive') }}</DropdownMenuItem>
                        <DropdownMenuItem v-if="ownSegment && segment.archived" data-test="restore-segment" @select="restore">{{ __('Restore') }}</DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </template>
            <template #links>
                <Link :href="`/segments/library?family=${segment.family ?? 'custom'}`" :title="__('Family: show All Segments in it')" :data-label="__('Family')" data-test="family-link">
                    <IconTag aria-hidden="true" /><span>{{ familyLabel(segment.family ?? 'custom') }}</span>
                </Link>
                <a
                    v-if="size"
                    :href="withPeriod(`/segments/${segment.id}?tab=members`, period?.query ?? null)"
                    :title="size.share === null ? __('Members') : __(':share of all members', { share: formatShare(size.share) })"
                    :data-label="__('Members')"
                    data-test="members-link"
                    @click.prevent="openTab('members')"
                >
                    <IconUsers aria-hidden="true" /><span>{{ size.members === 1 ? __('1 member') : __(':count members', { count: formatNumber(size.members) }) }}</span>
                </a>
                <template v-if="usedCampaigns.length === 1">
                    <RecordLink :href="`/campaigns/${usedCampaigns[0][0]}`" :name="usedCampaigns[0][1]" class="k-camp" :title="__('Used In')" :data-label="__('Used In')" data-test="used-in-link">
                        <IconSpeakerphone aria-hidden="true" /><span>{{ usedCampaigns[0][1] }}</span>
                    </RecordLink>
                </template>
                <Link
                    v-else-if="usedCampaigns.length > 1"
                    :href="`/campaigns?segment=${segment.id}`"
                    class="k-camp"
                    :title="__('Used In: show All Campaigns that send to it')"
                    :data-label="__('Used In')"
                    data-test="used-in-link"
                >
                    <IconSpeakerphone aria-hidden="true" /><span>{{ __(':count campaigns', { count: formatNumber(usedCampaigns.length) }) }}</span>
                </Link>
                <RecordLink v-for="use in usedAutomations" :key="use.key" :href="`/automations/${use.id}`" :name="use.name" class="k-auto" :title="__('Used In')" :data-label="__('Used In')" data-test="used-in-automation-link">
                    <IconRefresh aria-hidden="true" /><span>{{ use.name }}</span>
                </RecordLink>
                <Link v-if="ruleShort" :href="ruleHref" :title="ruleWords ?? undefined" :data-label="__('Rule')" data-test="rule-link">
                    <IconAdjustmentsHorizontal aria-hidden="true" /><span>{{ ruleShort }}</span>
                </Link>
            </template>
            <template #tabs>
                <SegTabs :model-value="tab" :tabs="tabs" :label="__('Segment')" class="self-start" @update:model-value="openTab" />
            </template>
        </RecordHead>

        <p v-if="segment.archived" class="form-note" data-test="archived-notice">
            {{ __('Archived: no Campaign can choose it, and the nightly build no longer counts it. Restore it from More actions (⋯).') }}
        </p>

        <!-- The dates drive Overview only, under the tabs as v1.1's period bar; the Members list is as at today. -->
        <div v-if="tab === 'overview' && facts && period && asOf && firstOrderOn" class="flex flex-wrap items-center gap-2">
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare />
        </div>

        <template v-if="tab === 'overview'">
            <Panel :title="__('Rule')" :description="__('All of these must be true, checked again every time the segment is used')" data-test="rule">
                <template #actions>
                    <Link :href="ruleHref" class="page-btn page-btn--sec page-btn--sm" data-test="rule-edit">{{ readOnly ? __('View') : __('Edit') }}</Link>
                </template>
                <p v-if="rules.all.length === 0" class="text-(length:--fs-sm) text-(--ink3)">{{ __('No conditions: every Member matches.') }}</p>
                <div v-else class="rule-toks">
                    <div v-for="(line, index) in ruleLines" :key="index" class="rule-tok-row" :data-test="`rule-line-${index}`">
                        <span class="rule-tok-l">{{ index === 0 ? __('If') : __('and') }}</span>
                        <div v-if="'any' in rules.all[index]" class="rule-tok-group">
                            <div v-for="(tokens, position) in line" :key="position" class="rule-tok-row">
                                <span class="rule-tok-l">{{ position === 0 ? __('either') : __('or') }}</span>
                                <span class="rule-tok">{{ tokens.fact }}</span>
                                <span class="rule-tok rule-tok--op">{{ tokens.operator }}</span>
                                <span v-if="tokens.value" class="rule-tok">{{ tokens.value }}</span>
                                <span v-if="tokens.window" class="rule-tok rule-tok--op">{{ tokens.window }}</span>
                            </div>
                        </div>
                        <template v-else>
                            <span class="rule-tok">{{ line[0].fact }}</span>
                            <span class="rule-tok rule-tok--op">{{ line[0].operator }}</span>
                            <span v-if="line[0].value" class="rule-tok">{{ line[0].value }}</span>
                            <span v-if="line[0].window" class="rule-tok rule-tok--op">{{ line[0].window }}</span>
                        </template>
                    </div>
                </div>
            </Panel>

            <AnalyticsEmpty v-if="!facts || !trend || !breakdown" :unavailable="unavailable" />

            <template v-else>
                <FigureTrendCard
                    :previous-label="comparisonLegend(period)"
                    :title="__('Segment Trend')"
                    :figures="trendFigures"
                    :points="trendPoints"
                    :empty="trend.firstRun ? __('First run in progress: the trend starts once it lands.') : __('No nightly build counted this Segment in the period.')"
                    class="seg-trend"
                    data-test="segment-trend"
                />

                <Panel v-if="usedIn.length > 0" :title="__('Used In')" :description="__('Campaigns and broadcasts that send to this segment')" panel-class="list-card" data-test="used-in">
                    <div class="data-tbl-wrap">
                        <table ref="usedTable" class="data-tbl data-tbl--list data-tbl--card used-tbl">
                            <thead>
                                <tr>
                                    <th>{{ __('Campaign') }}</th>
                                    <th>{{ __('Status') }}</th>
                                    <th>{{ __('Broadcast') }}</th>
                                    <th>{{ __('Sent') }}</th>
                                    <SortTh :sort="usedSort" column="messaged" class="r">{{ __('Messaged') }}</SortTh>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="use in usedSort.rows.value" :key="use.key" class="data-tbl-opens" :data-test="`used-in-${use.key}`" @click="openRow(use.href, $event)">
                                    <td>
                                        <RecordLink :href="use.href" :name="use.name" class="seg-name">
                                            <span class="id-tile" :class="use.kind === 'campaign' ? 'id-tile--camp' : 'id-tile--auto'" aria-hidden="true">
                                                <component :is="use.kind === 'campaign' ? IconSpeakerphone : IconRefresh" />
                                            </span>
                                            <b>{{ use.name }}</b>
                                        </RecordLink>
                                    </td>
                                    <td>
                                        <span class="status-chip" :class="use.tone">{{ use.status }}</span>
                                    </td>
                                    <td>{{ use.send }}</td>
                                    <td>{{ use.at }}</td>
                                    <td class="r tabular-nums">{{ use.messaged }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </Panel>

                <Panel
                    :title="__('Breakdown')"
                    :description="__('Who is in this segment as at :date, by tier or preferred order channel', { date: formatDate(asOf!) })"
                    panel-class="list-card"
                    data-test="breakdown"
                >
                    <template #actions>
                        <SegmentedSwitch v-model="breakdownBy" :options="breakdownOptions" :aria-label="__('Breakdown')" />
                    </template>

                    <p v-if="breakdownRows.length === 0" class="data-tbl-empty" data-test="breakdown-empty">{{ __('No members match this rule today.') }}</p>
                    <div v-else class="data-tbl-wrap">
                        <table ref="breakdownTable" class="data-tbl data-tbl--list data-tbl--card bd-tbl">
                            <colgroup>
                                <col />
                                <col class="bd-num" />
                                <col class="bd-share" />
                                <col class="bd-num" />
                            </colgroup>
                            <thead>
                                <tr>
                                    <th>{{ breakdownBy === 'tier' ? __('Tier') : __('Preferred Order Channel') }}</th>
                                    <SortTh :sort="breakdownSort" column="members" class="r">{{ __('Members') }}</SortTh>
                                    <SortTh :sort="breakdownSort" column="share" class="r">{{ __('Share') }}</SortTh>
                                    <SortTh :sort="breakdownSort" column="averageOrder" class="r" :title="__('What a Visit paid, over the last 91 days')">{{ __('Average Order') }}</SortTh>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in breakdownSort.rows.value" :key="row.key" :data-test="`breakdown-${row.key || 'none'}`">
                                    <td>{{ row.name }}</td>
                                    <td class="r tabular-nums">{{ row.members }}</td>
                                    <td class="r tabular-nums">{{ row.share }}</td>
                                    <td class="r tabular-nums">{{ row.averageOrder }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </Panel>
            </template>
        </template>

        <template v-else>
            <AnalyticsEmpty v-if="!facts || !members" :unavailable="unavailable" />
            <Panel v-else :title="__('Members')" :description="membersCaption" panel-class="list-card" data-test="members">
                <p v-if="members.rows === null" class="data-tbl-empty" data-test="members-hidden">{{ __('Names and mobile numbers are for staff who may see personal data.') }}</p>
                <div v-else class="data-tbl-wrap">
                    <table class="data-tbl data-tbl--list data-tbl--card mm-tbl">
                        <thead>
                            <tr>
                                <th>{{ __('Mobile') }}</th>
                                <th>{{ __('Name') }}</th>
                                <SortTh :sort="memberSort" column="lastSeen" class="r">{{ __('Last Seen') }}</SortTh>
                                <SortTh :sort="memberSort" column="visits" class="r">{{ __('Visits') }}</SortTh>
                                <SortTh :sort="memberSort" column="spend" class="r">{{ __('Lifetime Spend') }}</SortTh>
                                <th>{{ __('Can Be Messaged') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- No one matches: the table stays, its one row saying so (`segment.html`). -->
                            <tr v-if="members.rows.length === 0">
                                <td colspan="6" class="mm-empty" data-test="members-empty">{{ __('No members match this rule today.') }}</td>
                            </tr>
                            <tr v-for="member in memberSort.rows.value" :key="member.id" class="data-tbl-opens" :data-test="`member-${member.id}`" @click="openRow(`/members/${member.id}`, $event)">
                                <td>
                                    <RecordLink :href="`/members/${member.id}`" :name="formatPhone(member.phone)" class="font-semibold text-(--ink) tabular-nums">{{ formatPhone(member.phone) }}</RecordLink>
                                </td>
                                <td>
                                    <template v-if="member.name">{{ member.name }}</template>
                                    <span v-else class="text-(--ink3)">{{ __('No name') }}</span>
                                </td>
                                <td class="r tabular-nums">{{ lastSeen(member.lastVisitOn) }}</td>
                                <td class="r tabular-nums">{{ formatNumber(member.visits) }}</td>
                                <td class="r tabular-nums">{{ formatMoneyWhole(member.spend, 'MYR') }}</td>
                                <td>
                                    <TagChip v-if="member.reachable" tone="pos">{{ __('Yes') }}</TagChip>
                                    <span v-else class="text-(--ink3)">{{ __('No') }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Panel>
        </template>
    </CdpLayout>
</template>
