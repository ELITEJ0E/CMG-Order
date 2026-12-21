<script setup lang="ts">
import type { LedgerColumn, LedgerFilterValue, LedgerOption, LedgerSort } from '@genie/ui/components/ledger-table';
import { Link, router, usePage } from '@inertiajs/vue3';
import { IconDownload, IconPlus, IconUpload, IconX } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import { rhythmLabel, STAGES } from '@/analytics';
import { useShownColumns } from '@/components/list/columns';
import EditColumns from '@/components/list/EditColumns.vue';
import ListSearch from '@/components/list/ListSearch.vue';
import ListTable from '@/components/list/ListTable.vue';
import ListTabs from '@/components/list/ListTabs.vue';
import type { ListTab } from '@/components/list/ListTabs.vue';
import RecordLink from '@/components/list/RecordLink.vue';
import AddMemberDialog from '@/components/member/AddMemberDialog.vue';
import ReachableDrawer from '@/components/member/ReachableDrawer.vue';
import ConsentChip from '@/components/page/ConsentChip.vue';
import type { ConsentStatus } from '@/components/page/ConsentChip.vue';
import EmptyCard from '@/components/page/EmptyCard.vue';
import PageBar from '@/components/page/PageBar.vue';
import Panel from '@/components/page/Panel.vue';
import StageChip from '@/components/page/StageChip.vue';
import TierChip from '@/components/page/TierChip.vue';
import { __, formatDate, formatMoney, formatNumber } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { channelLabel, formatPhone, genderLabel, joinSourceLabel, MALAYSIAN_STATES, orderTypeLabel, stateLabel } from '@/members';
import { rememberedLink } from '@/periodScope';
import { searchWithoutPreview } from '@/records';
import { salesChannelLabel, stageLabel } from '@/segments';
import { stageMembersTip, termLabel, termTip } from '@/terms';
import { dayPartLabel, paymentLabel, readFilters, readSort, writeFilter, writeSort } from '@/transactions';
import type { FilterKinds } from '@/transactions';
import type { Channel, Gender, JoinSource, MemberChoices, MemberListQuery, MemberListRow, MemberPage, MemberStatus, MemberTabs, OrderNames, Rhythm, SharedProps } from '@/types/cdp';

/**
 * All Members (slice 15; CDP hi-fi v1.0 `members.html`): every Member of the Tenant, live from the Customer API, in
 * one card: tabs over the list, a search, the table and its pager. Filters, search, sort and page are the URL, so a
 * link or the way back from a profile keeps them. Staff who see counts only get the tabs' counts.
 */
const props = defineProps<{
    tabs: MemberTabs;
    /** The channels that make a Member reachable (the Reachable tab). */
    reachable: Channel[];
    /** The first day a Member counts as new (the New tab), `Y-m-d`. */
    newSince: string;
    /** Today in Malaysia, `Y-m-d`: Last Seen counts days from it. */
    today: string;
    /** Null for staff who see counts only. */
    list: MemberPage | null;
    /** The ticked Segments have more Members than a filter passes: the list is empty. */
    tooManyInSegments: boolean;
    choices: MemberChoices | null;
    names: OrderNames;
    query: MemberListQuery;
    /** View N Failed Members (CP-27): the Campaign the list is narrowed to, its name null when there is no such Campaign. */
    failedCampaign: { id: number; name: string | null } | null;
    defaultColumns: string[];
    sortable: string[];
    maxSegmentMembers: number;
    /** The day the Segments were last refreshed for, or null before the first refresh. */
    segmentsAsOf: string | null;
    /** Tier names by code. */
    tiers: Record<string, string>;
    /** The Tenant has the mobile app. */
    push: boolean;
    can: { viewPersonal: boolean; export: boolean; buildSegments: boolean; addMember: boolean };
}>();

/** How each column's filter is written in the URL (MemberFilterKind). */
const MEMBER_FILTERS: FilterKinds = {
    id: 'contains',
    phone: 'contains',
    name: 'contains',
    email: 'contains',
    stage: 'oneOf',
    tier: 'oneOf',
    joinedThrough: 'oneOf',
    joinedOutlet: 'oneOf',
    gender: 'oneOf',
    city: 'contains',
    state: 'oneOf',
    rhythm: 'oneOf',
    profileComplete: 'oneOf',
    app: 'oneOf',
    consent: 'oneOf',
    segments: 'oneOf',
    lastVisit: 'range',
    joined: 'range',
    birthday: 'range',
    firstVisit: 'range',
    visits: 'range',
    points: 'range',
    usualGap: 'range',
    spent: 'range',
    averageSpend: 'range',
    addresses: 'range',
    referrals: 'range',
    referredBy: 'contains',
};

const page = usePage<SharedProps>();
/** Import Members, for those who may (CDP hi-fi `members.html`'s page bar and empty state). */
const canImport = computed(() => page.props.nav.import);
/** Add Member (HITL 61), for those who may edit a Member's personal data. */
const adding = ref(false);
const JOIN_SOURCES: JoinSource[] = ['pos', 'mini_program', 'app', 'staff', 'import'];
const GENDERS: Gender[] = ['female', 'male', 'other'];
const RHYTHMS: Rhythm[] = ['weekly', 'fortnightly', 'monthly', 'occasional', 'not_known_yet'];

const dash = '—';
const money = (sen: number | null): string => (sen === null ? dash : formatMoney(sen, 'MYR'));
const day = (date: string | null): string => (date === null ? dash : formatDate(date));
const yesNo = (value: boolean): string => (value ? __('Yes') : __('No'));
const options = (values: string[], label: (value: string) => string): LedgerOption[] => values.map((value) => ({ value, label: label(value) }));
const yesNoOptions = (): LedgerOption[] => [{ value: 'yes', label: __('Yes') }, { value: 'no', label: __('No') }];
const outletName = (id: string | null): string => (id === null ? dash : (props.names.outlets[id] ?? id));
const tierName = (code: string | null): string => (code === null ? dash : (props.tiers[code] ?? code));

/** Days since a day, as the prototype's Last Seen: "3d". */
function daysAgo(date: string | null): string {
    if (date === null) {
        return dash;
    }

    const days = Math.round((Date.parse(props.today) - Date.parse(date)) / 86_400_000);

    return __(':daysd', { days: formatNumber(Math.max(0, days)) });
}

/** Columns only a Tenant with the mobile app has: referrals are made in the app. */
const APP_ONLY = ['app', 'referrals', 'referredBy'];

/** Marketing in one word: Do Not Direct Market before No consent, as the chip shows it. */
function consentStatus(row: MemberListRow): ConsentStatus {
    if (row.stage === 'anonymised') {
        return 'anonymised';
    }

    if (row.consent.length > 0) {
        return 'consented';
    }

    return row.dnd ? 'do_not_market' : 'none';
}

function consentLabel(row: MemberListRow): string {
    return { anonymised: __('Anonymised'), consented: __('Consented'), do_not_market: __('Do Not Direct Market'), none: __('No consent') }[consentStatus(row)];
}

/** The Statuses: the Lifecycle Stages, and Anonymised for the Closed tab (HITL 10b). */
const STATUSES: MemberStatus[] = [...STAGES, 'anonymised'];

/** A column, with the Edit Columns section it is listed under (the prototype's). */
type MemberColumn = LedgerColumn<MemberListRow> & { section: string };

const columns = computed<MemberColumn[]>(() => {
    const choices = props.choices ?? { tier: [], joinedOutlet: [], segments: [] };
    const channels: Channel[] = props.push ? ['sms', 'email', 'whatsapp', 'push'] : ['sms', 'email', 'whatsapp'];
    const member = __('Member');
    const engagement = __('Engagement');
    const preferences = __('Preferences');
    const signUp = __('Sign-up');
    const sortable = (key: string): boolean => props.sortable.includes(key);
    const dates = (key: keyof MemberListRow & string, label: string, section: string, value: (row: MemberListRow) => string | null, width = 130): MemberColumn => ({
        key, label, section, width, sortable: sortable(key), sortFirst: 'desc', filter: { kind: 'dates' }, value: (row) => day(value(row)),
    });
    const count = (key: keyof MemberListRow & string, label: string, section: string, value: (row: MemberListRow) => number | null, width = 110): MemberColumn => ({
        key, label, section, width, align: 'end', sortable: sortable(key), sortFirst: 'desc', filter: { kind: 'range' }, value: (row) => (value(row) === null ? dash : formatNumber(value(row) as number)),
    });
    const amount = (key: keyof MemberListRow & string, label: string, section: string, value: (row: MemberListRow) => number | null, width = 150): MemberColumn => ({
        key, label, section, width, align: 'end', sortable: sortable(key), sortFirst: 'desc', filter: { kind: 'range', prefix: 'RM', decimals: true }, value: (row) => money(value(row)),
    });
    const oneOf = (key: keyof MemberListRow & string, label: string, section: string, choices: LedgerOption[], value: (row: MemberListRow) => string, width = 140): MemberColumn => ({
        key, label, section, width, sortable: sortable(key), filter: { kind: 'oneOf', options: choices }, value,
    });

    const all: MemberColumn[] = [
        { key: 'id', label: __('Member ID'), section: '', width: 150, sortable: sortable('id'), filter: { kind: 'contains', placeholder: __('Type to filter') }, value: (row) => row.code },
        { key: 'phone', label: termLabel('mobile'), tip: termTip('mobile'), section: member, width: 160, sortable: sortable('phone'), filter: { kind: 'contains' }, value: (row) => (row.phone === null ? __('Anonymised') : formatPhone(row.phone)) },
        { key: 'name', label: __('Name'), section: member, width: 190, sortable: sortable('name'), filter: { kind: 'contains' }, value: (row) => row.name ?? dash },
        { key: 'email', label: __('Email'), section: member, width: 220, sortable: sortable('email'), filter: { kind: 'contains' }, value: (row) => row.email ?? dash },
        dates('birthday', __('Birthday'), member, (row) => row.birthday),
        oneOf('gender', __('Gender'), member, [...GENDERS.map((gender) => ({ value: gender, label: genderLabel(gender) })), { value: 'none', label: __('Not given') }], (row) => (row.gender === null ? dash : genderLabel(row.gender)), 120),
        { ...count('addresses', __('Addresses'), member, (row) => row.addresses, 114), tip: __('How many delivery addresses this member holds.') },
        { key: 'city', label: __('City'), tip: __('City of the member\'s primary delivery address.'), section: member, width: 154, sortable: sortable('city'), filter: { kind: 'contains' }, value: (row) => row.city ?? dash },
        {
            ...oneOf('state', __('State'), member, [...MALAYSIAN_STATES.map((state) => ({ value: state, label: stateLabel(state) })), { value: 'none', label: __('Not given') }], (row) => (row.state === null ? dash : stateLabel(row.state))),
            tip: __('State of the member\'s primary delivery address.'),
        },
        { ...oneOf('app', termLabel('app'), member, yesNoOptions(), (row) => yesNo(row.app), 130), tip: termTip('app') },
        oneOf('profileComplete', __('Profile Complete'), member, yesNoOptions(), (row) => yesNo(row.profileComplete), 150),
        { ...oneOf('stage', termLabel('status'), engagement, STATUSES.map((stage) => ({ value: stage, label: statusLabel(stage) })), (row) => statusLabel(row.stage), 130), tip: termTip('status') },
        { ...dates('lastVisit', __('Last Seen'), engagement, (row) => row.lastVisit, 120), value: (row) => daysAgo(row.lastVisit) },
        { ...count('visits', termLabel('orders'), engagement, (row) => row.visits, 100), tip: termTip('orders') },
        { ...amount('spent', termLabel('sales'), engagement, (row) => row.spent), tip: termTip('sales') },
        { ...amount('averageSpend', termLabel('aov'), engagement, (row) => row.averageSpend, 180), tip: termTip('aov') },
        { ...count('usualGap', termLabel('cadence'), engagement, (row) => (row.usualGap === null ? null : Math.round(row.usualGap)), 130), value: (row) => (row.usualGap === null ? dash : __(':daysd', { days: formatNumber(Math.round(row.usualGap)) })), tip: termTip('cadence') },
        oneOf('rhythm', __('Rhythm'), engagement, RHYTHMS.map((rhythm) => ({ value: rhythm, label: rhythmLabel(rhythm) })), (row) => rhythmLabel(row.rhythm), 130),
        { ...count('points', termLabel('pointsHeld'), engagement, (row) => row.points, 120), tip: termTip('pointsHeld') },
        {
            ...count('referrals', __('Referrals'), engagement, (row) => row.referrals, 104),
            tip: __('Successful referrals this member has made: friends who joined with their invite and placed a qualifying first order.'),
        },
        {
            key: 'referredBy',
            label: termLabel('referredBy'),
            tip: termTip('referredBy'),
            section: engagement,
            width: 164,
            sortable: false,
            filter: { kind: 'contains', placeholder: __('e.g. 012 3456') },
            value: (row) => (row.referredBy === null ? dash : row.referredBy.startsWith('+') ? formatPhone(row.referredBy) : row.referredBy),
        },
        oneOf('tier', __('Tier'), engagement, [...options(choices.tier, tierName), { value: 'none', label: __('No tier') }], (row) => tierName(row.tier), 110),
        {
            ...oneOf(
                'consent',
                termLabel('marketing'),
                engagement,
                [
                    ...channels.map((channel) => ({ value: channel, label: channelLabel(channel) })),
                    { value: 'none', label: __('No consent') },
                    { value: 'dnd', label: __('Do Not Direct Market') },
                ],
                // The prototype's words (HITL 8): one status, the channels on hover. The filter keeps the channels: Reachable is consent to the ones the CDP sends on.
                (row) => consentLabel(row),
                170,
            ),
            tip: termTip('marketing'),
        },
        {
            key: 'segments',
            label: __('Segments'),
            section: engagement,
            width: 220,
            sortable: false,
            filter: { kind: 'oneOf', options: choices.segments.map((segment) => ({ value: String(segment.id), label: segment.name })) },
            value: (row) => (row.segments.length === 0 ? dash : row.segments.map((segment) => segment.name).join(', ')),
        },
        dates('firstVisit', __('First Visit'), engagement, (row) => row.firstVisit),
        // From the warehouse, for the page's rows only: they neither sort nor filter (D8).
        { key: 'favouriteOutlet', label: termLabel('prefOutlet'), tip: termTip('prefOutlet'), section: preferences, width: 160, sortable: false, value: (row) => outletName(row.favouriteOutlet) },
        { key: 'mainChannel', label: termLabel('prefChannel'), tip: termTip('prefChannel'), section: preferences, width: 200, sortable: false, value: (row) => (row.mainChannel === null ? dash : salesChannelLabel(row.mainChannel)) },
        { key: 'mainDayPart', label: __('Preferred Day Part'), section: preferences, width: 170, sortable: false, value: (row) => (row.mainDayPart === null ? dash : dayPartLabel(row.mainDayPart)) },
        { key: 'mainOrderType', label: __('Preferred Order Type'), section: preferences, width: 190, sortable: false, value: (row) => (row.mainOrderType === null ? dash : orderTypeLabel(row.mainOrderType)) },
        { key: 'mainPayment', label: __('Preferred Payment'), section: preferences, width: 170, sortable: false, value: (row) => (row.mainPayment === null ? dash : paymentLabel(row.mainPayment)) },
        { ...oneOf('joinedThrough', termLabel('acqSource'), signUp, JOIN_SOURCES.map((source) => ({ value: source, label: joinSourceLabel(source) })), (row) => joinSourceLabel(row.joinedThrough), 180), tip: termTip('acqSource') },
        { ...oneOf('joinedOutlet', termLabel('acqOutlet'), signUp, [...options(choices.joinedOutlet, outletName), { value: 'none', label: __('No outlet') }], (row) => outletName(row.joinedOutlet), 180), tip: termTip('acqOutlet') },
        { ...dates('joined', termLabel('joined'), signUp, (row) => row.joined), tip: termTip('joined') },
    ];

    // App Account and the referrals are the mobile app's: a Tenant without it never sees them.
    return props.push ? all : all.filter((column) => !APP_ONLY.includes(column.key));
});

/** Member ID is always shown (the prototype's): Edit Columns lists the others. */
const pickable = computed(() => columns.value.filter((column) => column.key !== 'id'));

/**
 * The columns shown, kept per browser (D9), under the hi-fi's own key: a choice made among the midfi's columns starts
 * again from the hi-fi's defaults.
 */
const pickableDefaults = computed(() => props.defaultColumns.filter((key) => key !== 'id'));
const picked = useShownColumns('cdp.members.columns.hifi', { known: pickable.value.map((column) => column.key), defaults: pickableDefaults.value });
const visible = computed(() => ['id', ...picked.value]);

const filters = computed(() => readFilters(MEMBER_FILTERS, props.query.filter));
const sort = computed(() => readSort(props.query.sort));
const filtered = computed(() => Object.keys(props.query.filter ?? {}).length > 0 || Boolean(props.query.q) || Boolean(props.query.whatsappFailed));

/** The list as the URL asks for it, with one thing changed. Any change but the page goes back to page 1. */
function visit(change: { filter?: Record<string, string>; sort?: string; q?: string; page?: number; whatsappFailed?: null }): void {
    const filter = change.filter ?? props.query.filter ?? {};
    const q = change.q ?? props.query.q ?? '';
    const whatsappFailed = change.whatsappFailed === null ? null : props.query.whatsappFailed;

    router.get(
        '/members',
        {
            ...(q ? { q } : {}),
            ...(Object.keys(filter).length > 0 ? { filter } : {}),
            ...(whatsappFailed ? { whatsappFailed } : {}),
            sort: change.sort ?? props.query.sort,
            per: props.query.per,
            page: change.page ?? 1,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function filterBy(key: string, value: LedgerFilterValue | null): void {
    const filter = { ...(props.query.filter ?? {}) };

    if (value === null) {
        delete filter[key];
    } else {
        filter[key] = writeFilter(MEMBER_FILTERS, key, value);
    }

    visit({ filter });
}

function statusLabel(status: MemberStatus): string {
    return status === 'anonymised' ? __('Anonymised') : stageLabel(status);
}

/**
 * The tabs (the prototype's): each a view of the list, set as a filter on its column, so the column's menu shows it
 * and a link keeps it. A tab keeps the other columns' filters and the search.
 */
type MemberTab = ListTab & { filter: Record<string, string> };

const memberTabs = computed((): MemberTab[] => [
    { key: 'all', label: __('All'), count: props.tabs.members, filter: {} as Record<string, string>, tip: __('Every member whose account is open. Closed accounts are left out.') },
    { key: 'active', label: stageLabel('active'), count: props.tabs.active, filter: { stage: 'active' }, tip: stageMembersTip('active') },
    { key: 'lapsing', label: stageLabel('lapsing'), count: props.tabs.lapsing, filter: { stage: 'lapsing' }, tip: stageMembersTip('lapsing') },
    { key: 'at_risk', label: stageLabel('at_risk'), count: props.tabs.atRisk, filter: { stage: 'at_risk' }, tip: stageMembersTip('at_risk') },
    { key: 'dormant', label: stageLabel('dormant'), count: props.tabs.dormant, filter: { stage: 'dormant' }, tip: stageMembersTip('dormant') },
    {
        key: 'reachable',
        label: __('Reachable'),
        count: props.tabs.reachable,
        filter: { consent: props.reachable.join(',') },
        tip: props.push
            ? __(
                  'Members with marketing consent to SMS, WhatsApp or app push: the most any campaign can reach. WhatsApp counts by consent: whether a number is on WhatsApp is known only as the message goes out. A member can be on several broadcast channels, so the channel counts overlap.',
              )
            : __(
                  'Members with marketing consent to SMS or WhatsApp: the most any campaign can reach. WhatsApp counts by consent: whether a number is on WhatsApp is known only as the message goes out. A member can be on both, so the channel counts overlap.',
              ),
    },
    { key: 'new', label: __('New in the Last 28 Days'), count: props.tabs.new, filter: { joined: `${props.newSince}..` }, tip: __('Members who signed up in the last 28 days, up to today.') },
    // Closed accounts, left out of every other tab: the anonymised Members (HITL 5, 10b).
    { key: 'closed', label: __('Closed'), count: props.tabs.closed, filter: { stage: 'anonymised' }, tip: __('Accounts no longer open, left out of All: personal data removed on request.') },
]);

/** The filters a tab sets: choosing a tab replaces them. */
const TAB_KEYS = ['stage', 'consent', 'joined'];

const tab = computed(() => {
    const filter = props.query.filter ?? {};
    const set = TAB_KEYS.filter((key) => filter[key] !== undefined);
    const match = memberTabs.value.find((one) => {
        const keys = Object.keys(one.filter);

        return keys.length === set.length && keys.every((key) => filter[key] === one.filter[key]);
    });

    // A filter on Status, Marketing or Joined that no tab sets: no tab is chosen.
    return match?.key ?? '';
});

function pickTab(key: string): void {
    const chosen = memberTabs.value.find((one) => one.key === key);

    if (!chosen || !props.list) {
        return;
    }

    const filter = Object.fromEntries(Object.entries(props.query.filter ?? {}).filter(([column]) => !TAB_KEYS.includes(column)));

    visit({ filter: { ...filter, ...chosen.filter } });
}

/** The Reachable drawer (MB-2), and where its links go: a tab, or the Marketing filter on why a Member can't be reached. */
const reaching = ref(false);

function showReach(view: 'reachable' | 'none' | 'dnd'): void {
    if (view === 'reachable') {
        pickTab('reachable');

        return;
    }

    if (!props.list) {
        return;
    }

    const filter = Object.fromEntries(Object.entries(props.query.filter ?? {}).filter(([column]) => !TAB_KEYS.includes(column)));

    visit({ filter: { ...filter, consent: view } });
}

/** The ticked Segments, for the message when they have too many Members to filter by (D5). */
const tickedSegments = computed(() => {
    const ids = (props.query.filter?.segments ?? '').split(',');

    return (props.choices?.segments ?? []).filter((segment) => ids.includes(String(segment.id)));
});

/** The export is the list as filtered, searched and sorted, in the columns shown (D2). */
const exportHref = computed(() => {
    const params = new URLSearchParams();

    for (const [key, value] of Object.entries(props.query.filter ?? {})) {
        params.set(`filter[${key}]`, value);
    }

    if (props.query.q) {
        params.set('q', props.query.q);
    }

    if (props.query.whatsappFailed) {
        params.set('whatsappFailed', String(props.query.whatsappFailed));
    }

    params.set('sort', props.query.sort);
    params.set('columns', columns.value.filter((column) => visible.value.includes(column.key)).map((column) => column.key).join(','));

    return `/members/export?${params.toString()}`;
});

/** Its phone names a Member's record; an anonymised Member has only their Member ID (HITL 10b). */
const recordName = (row: MemberListRow): string => (row.phone === null ? row.code : formatPhone(row.phone));

/** A Member's profile, with the way back to this list as it is now (D4). */
function memberHref(row: MemberListRow): string {
    const search = searchWithoutPreview(page.url);

    return search ? `/members/${row.id}?back=${encodeURIComponent(search)}` : `/members/${row.id}`;
}
</script>

<template>
    <CdpLayout :title="__('All Members')">
        <PageBar :scope="__('Every member who has joined, as at today')">
            <Link v-if="canImport" href="/members/imports" class="page-btn page-btn--sec" data-test="import-members">
                <IconUpload aria-hidden="true" />{{ __('Import Members') }}
            </Link>
            <button v-if="can.addMember" type="button" class="page-btn" data-test="add-member" @click="adding = true"><IconPlus aria-hidden="true" />{{ __('Add Member') }}</button>
        </PageBar>

        <AddMemberDialog v-if="can.addMember" v-model:open="adding" />
        <ReachableDrawer v-model:open="reaching" @show="showReach" />

        <EmptyCard
            v-if="tabs.members === 0"
            :title="__('No members yet')"
            :line="canImport ? __('Members appear here when they join or are imported from a file.') : __('Members appear here when they join at your Genie POS tills or in the mini program.')"
            :action="canImport ? { label: __('Import Members'), href: '/members/imports' } : null"
            data-test="members-empty"
        />

        <Panel v-else :title="__('All Members')" panel-class="list-card list-card--members" data-test="members-card">
            <template v-if="list" #actions>
                <span class="wt-count" data-test="result-count">
                    {{ __('Showing :shown of :total members', { shown: formatNumber(list.total), total: formatNumber(tabs.members) }) }}
                </span>
            </template>

            <div class="mtabs">
                <ListTabs :model-value="list ? tab : 'all'" :tabs="memberTabs" :label="__('Member views')" data-test="member-tabs" @update:model-value="pickTab" />
                <!-- Reachable keeps its broadcast channels one click away (v1.1 `#stabx`). -->
                <button v-if="list && tab === 'reachable'" type="button" class="lnk-btn mtabs-x" data-test="reach-open" @click="reaching = true">{{ __('Who can get each broadcast channel') }}</button>
            </div>

            <template v-if="list">
                <div class="wt-bar">
                    <span v-if="failedCampaign" class="ev-chip" data-test="failed-campaign">
                        {{ failedCampaign.name ? __('WhatsApp failed: :campaign', { campaign: failedCampaign.name }) : __('WhatsApp failed') }}
                        <button type="button" class="ev-chip-clear" :aria-label="__('Show all members')" @click="visit({ whatsappFailed: null })"><IconX aria-hidden="true" /></button>
                    </span>
                    <ListSearch :model-value="query.q ?? ''" :placeholder="__('Search Member ID, mobile, name or email')" @update:model-value="(q: string) => visit({ q })" />
                    <button v-if="filtered" type="button" class="wt-clear" data-test="clear-filters" @click="visit({ filter: {}, q: '', whatsappFailed: null })">{{ __('Clear Filters') }}</button>
                    <div class="wt-acts">
                        <span v-if="segmentsAsOf && visible.includes('segments')" class="wt-count" data-test="segments-as-of">
                            {{ __('Segments as of :date', { date: formatDate(segmentsAsOf) }) }}
                        </span>
                        <a v-if="can.export" :href="exportHref" download class="wt-btn" :title="__('Exports hold personal data and are logged.')" data-test="export">
                            <IconDownload aria-hidden="true" />{{ __('Export') }}
                        </a>
                        <EditColumns v-model="picked" :columns="pickable" :defaults="pickableDefaults" />
                    </div>
                </div>

                <ListTable
                    :columns="columns"
                    :visible="visible"
                    :rows="list.rows"
                    :row-key="(row) => row.id"
                    :row-href="memberHref"
                    :row-title="recordName"
                    :sort="sort"
                    :filters="filters"
                    :page="list"
                    @sort="(next: LedgerSort) => visit({ sort: writeSort(next) })"
                    @filter="filterBy"
                    @page="(next: number) => visit({ page: next })"
                >
                    <template #cell-id="{ row, value }">
                        <RecordLink :href="memberHref(row)" :name="recordName(row)" :title="value" :data-test="`member-${row.id}`">{{ value }}</RecordLink>
                    </template>

                    <template #cell-phone="{ value }">
                        <b class="font-bold">{{ value }}</b>
                    </template>

                    <template #cell-stage="{ row }">
                        <StageChip :stage="row.stage" />
                    </template>

                    <template #cell-tier="{ row, value }">
                        <TierChip v-if="row.tier" :code="row.tier" :tiers="tiers" />
                        <template v-else>{{ value }}</template>
                    </template>

                    <template #cell-consent="{ row }">
                        <ConsentChip v-if="consentStatus(row) !== 'consented'" :status="consentStatus(row)" />
                        <ConsentChip v-else status="consented" :title="row.consent.map(channelLabel).join(', ')" data-test="consent-channels" />
                    </template>

                    <template #cell-segments="{ value }">
                        <span :title="value">{{ value }}</span>
                    </template>

                    <template #empty>
                        <template v-if="tooManyInSegments">
                            <p class="font-semibold text-(--ink)" data-test="too-many-in-segments">{{ __('Too many Members in these Segments to list') }}</p>
                            <p class="mt-1">{{ __('A Segment filter lists up to :max Members. Tick a smaller Segment, or open the Segment itself.', { max: formatNumber(maxSegmentMembers) }) }}</p>
                            <div v-if="can.buildSegments && tickedSegments.length > 0" class="mt-3 flex flex-wrap justify-center gap-2">
                                <Link v-for="segment in tickedSegments" :key="segment.id" :href="rememberedLink(`/segments/${segment.id}`)" class="page-btn page-btn--sec">{{ segment.name }}</Link>
                            </div>
                        </template>
                        <span v-else data-test="no-members">{{ __('No members match these filters.') }}</span>
                    </template>
                </ListTable>

                <p v-if="can.export" class="list-note" data-test="pdpa-note">
                    {{ __('Exports hold personal data and are logged. Keep them as the PDPA asks: only for their purpose, stored safely, deleted when done.') }}
                </p>
            </template>

            <p v-else class="list-note" data-test="counts-only">
                {{ __('Your role shows totals only. Ask your administrator if you need to see Members\' details.') }}
            </p>
        </Panel>
    </CdpLayout>
</template>
