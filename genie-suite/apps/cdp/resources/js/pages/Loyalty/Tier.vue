<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { Link } from '@inertiajs/vue3';
import { IconAward, IconBolt, IconStar, IconUsers } from '@tabler/icons-vue';
import type { Component } from 'vue';
import { computed, useTemplateRef } from 'vue';
import { changeOf } from '@/change';
import type { Better } from '@/change';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import FigureTrendCard from '@/components/charts/FigureTrendCard.vue';
import type { TrendFigure } from '@/components/charts/FigureTrendCard.vue';
import RecordLink from '@/components/list/RecordLink.vue';
import Panel from '@/components/page/Panel.vue';
import RecordHead from '@/components/page/RecordHead.vue';
import { figureCell, textCell } from '@/exportCells';
import { __, formatDecimal, formatMoney, formatNumber, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { comparisonLegend, periodSearch, withPeriod } from '@/periodScope';
import { countAxis, intervalSteps, periodPoints } from '@/trend';
import type { AnalyticsBase, BucketLink, LoyaltyFigure, LoyaltyPoints, LoyaltyTierPage, LoyaltyTierProfile } from '@/types/cdp';

/**
 * A tier's page (HITL 3 group C, C1; CDP hi-fi `tier.html`), opened from its row on Loyalty Performance as a slide-in,
 * with Open Full Page landing here. Tier Trend: its points issued, used and expired in the chosen dates and
 * outstanding at each point's end, against the period before; Profile: its share of the Members, their sales and the
 * points outstanding, and its rules. The figures are the tier's Members' on the as-of date, as Loyalty Performance's.
 * Its header is v1.1's (HITL 76): a tile, the name, *Tier N of M*, and links to its Members and to Loyalty Rules.
 */
const props = defineProps<
    AnalyticsBase & {
        tier: LoyaltyTierPage;
        /** The programme's points-to-cash rate: points for each unit, and the unit in sen. */
        redemption: { points: number; unit: number };
        points?: LoyaltyPoints;
        profile?: LoyaltyTierProfile;
        /** All Members filtered to the tier, for members.view_personal. */
        membersHref: string | null;
        /** *Save as Segment*, for segments.build. */
        segment: BucketLink | null;
        /** Edit Tier Settings, for loyalty.configure. */
        editHref: string | null;
        /** Loyalty Rules, which the header's Qualifies and Earn Rate open, for loyalty.configure. */
        rulesHref: string | null;
    }
>();

const dash = '—';

const FIGURES: { key: Exclude<LoyaltyFigure, 'liability'>; label: string; tip: string; unit: string; better: Better; stock: boolean }[] = [
    { key: 'issued', label: __('Points Issued'), tip: __('Points the tier\'s Members earned in the chosen dates: on their orders, order changes and profile offers.'), unit: 'count', better: 'higher', stock: false },
    { key: 'used', label: __('Points Used'), tip: __('Points the tier\'s Members spent in the chosen dates, as a cash discount or on a Reward, less what refunds and voids gave back.'), unit: 'count', better: 'higher', stock: false },
    { key: 'expired', label: __('Points Expired'), tip: __('Points of the tier\'s Members that reached their expiry in the chosen dates without being spent.'), unit: 'count', better: 'lower', stock: false },
    // A balance many times the flows' size: its own scale.
    { key: 'outstanding', label: __('Points Outstanding'), tip: __('Points the tier\'s Members held at each day\'s end: earned and not yet spent or expired.'), unit: 'balance', better: 'lower', stock: true },
];

const trendFigures = computed<TrendFigure[]>(() =>
    FIGURES.map((figure) => {
        const points = props.points;
        const now = points ? points.now[figure.key] : null;
        const before = points ? (figure.stock ? (points.before?.outstanding ?? null) : (points.was?.[figure.key as 'issued' | 'used' | 'expired'] ?? null)) : null;

        return {
            key: figure.key,
            label: figure.label,
            tip: figure.tip,
            value: now === null ? dash : formatNumber(now),
            change: changeOf(now, before, { better: figure.better }),
            format: formatNumber,
            axisLabel: countAxis,
            unit: figure.unit,
            series: points?.series[figure.key] ?? [],
            previous: points?.previous?.[figure.key] ?? null,
        };
    }),
);

const trendPoints = computed(() => (props.period ? periodPoints(props.period) : []));

const share = (part: number, whole: number): string => (whole === 0 ? dash : formatShare(part / whole));

/** The links row's Members (`tier.html` `entityLinks`), once there are figures: how many, their share as the tip. */
const members = computed(() => {
    const profile = props.profile;

    return profile
        ? {
              text: profile.members === 1 ? __('1 member') : __(':count members', { count: formatNumber(profile.members) }),
              tip: __(':share of all members', { share: share(profile.members, profile.allMembers) }),
          }
        : null;
});

/**
 * The links row's rules, which Loyalty Rules sets: where the tier starts, and what it earns (HITL 76: base × multiplier).
 * They open Loyalty Rules for staff who may change them; for the rest they are words, named by their label.
 */
const ruleLinks = computed<{ key: string; label: string; icon: Component; text: string }[]>(() => {
    const points = formatNumber(props.tier.fromPoints);

    return [
        {
            key: 'qualifies',
            label: __('Qualifies'),
            icon: IconAward,
            text: props.tier.entry ? __('Entry tier') : props.tier.period === 'calendar_year' ? __(':points pts a calendar year', { points }) : __(':points pts/yr', { points }),
        },
        {
            key: 'earn',
            label: __('Earn Rate'),
            icon: IconBolt,
            text: props.tier.earnRate === 1 ? __('1 point per RM 1') : __(':rate points per RM 1', { rate: formatDecimal(props.tier.earnRate, 2) }),
        },
    ];
});

/** The prototype's label and value rows. */
const profileRows = computed<[string, string, string][]>(() => {
    const profile = props.profile;
    const rate = formatDecimal(props.tier.earnRate, 2);
    const rules: [string, string, string][] = [
        ['qualifies', __('Qualifies At'), props.tier.entry ? __('Entry tier') : props.tier.period === 'calendar_year' ? __(':points points a calendar year', { points: formatNumber(props.tier.fromPoints) }) : __(':points points a year', { points: formatNumber(props.tier.fromPoints) })],
        ['earn', __('Earn Rate'), props.tier.earnRate === 1 ? __('1 point for each RM 1 spent') : __(':rate points for each RM 1 spent', { rate })],
    ];

    if (!profile) {
        return rules;
    }

    return [
        ['members', __('Members'), __(':members (:share of all members)', { members: formatNumber(profile.members), share: share(profile.members, profile.allMembers) })],
        ['sales', __('Member Sales'), profile.allSales === 0 ? __('No member sales in the chosen dates') : __(':share of member sales in the chosen dates', { share: share(profile.sales, profile.allSales) })],
        ['liability', __('Estimated Liability'), __(':money (:share of points outstanding)', { money: formatMoney(profile.liability, 'MYR'), share: share(profile.points, profile.allPoints) })],
        ['average', __('Average Points'), profile.members === 0 ? dash : __(':points per member', { points: formatNumber(Math.round(profile.points / profile.members)) })],
        ...rules,
    ];
});

const profileList = useTemplateRef<HTMLElement>('profileList');

/** The Profile in the page's Excel export: a row a line, as it reads. */
useExportSection(
    () => ({ columns: ['', ''], rows: profileRows.value.map(([, label, value]) => [textCell(label), figureCell(value)]) }),
    () => profileList.value,
);

const liabilityTip = computed(() =>
    __('At :money per :points points, the programme\'s rate now.', { money: formatMoney(props.redemption.unit, 'MYR'), points: formatNumber(props.redemption.points) }),
);

/** Back to Loyalty Performance over the same dates and comparison. */
const performanceHref = computed(() => `/loyalty/analytics${periodSearch(props.period?.query ?? {})}`);
</script>

<template>
    <CdpLayout :title="tier.name" :back-href="performanceHref" :trail="{ list: __('Loyalty Performance'), href: performanceHref, kind: __('Tier'), tile: 'tier', icon: IconStar, name: tier.name }">
        <!-- The tier's header (v1.1 `tier.html`, HITL 76): its tile, its name, its place in the ladder, and what it is. -->
        <RecordHead :name="tier.name" kind="tier" :icon="IconStar" name-test="tier-name">
            <template #chips>
                <span class="status-chip status-chip--plain" data-test="tier-place">{{ __('Tier :position of :count', { position: tier.position, count: tier.count }) }}</span>
            </template>
            <template v-if="membersHref || segment || editHref" #actions>
                <Link v-if="membersHref" :href="membersHref" class="page-btn" data-test="tier-members">{{ __('View Members in This Tier') }}</Link>
                <RecordLink v-if="segment" :href="withPeriod(segment.href, period?.query ?? null)" class="page-btn page-btn--sec" data-test="tier-segment">
                    {{ segment.existing ? __('Open Segment') : __('Save as Segment') }}
                </RecordLink>
                <Link v-if="editHref" :href="editHref" class="page-btn page-btn--sec" data-test="tier-edit">{{ __('Edit :tier', { tier: tier.name }) }}</Link>
            </template>
            <template #links>
                <template v-if="members">
                    <Link v-if="membersHref" :href="membersHref" :title="members.tip" :data-label="__('Members')" data-test="tier-members-link"><IconUsers aria-hidden="true" /><span>{{ members.text }}</span></Link>
                    <span v-else :title="members.tip" :data-label="__('Members')" data-test="tier-members-link"><IconUsers aria-hidden="true" />{{ members.text }}</span>
                </template>
                <template v-for="link in ruleLinks" :key="link.key">
                    <Link v-if="rulesHref" :href="rulesHref" :class="{ 'k-tier': link.key === 'qualifies' }" :title="__('Configured in Loyalty Rules')" :data-label="link.label" :data-test="`tier-${link.key}-link`"><component :is="link.icon" aria-hidden="true" /><span>{{ link.text }}</span></Link>
                    <span v-else :class="{ 'k-tier': link.key === 'qualifies' }" :title="link.label" :data-label="link.label" :data-test="`tier-${link.key}-link`"><component :is="link.icon" aria-hidden="true" />{{ link.text }}</span>
                </template>
            </template>
        </RecordHead>

        <AnalyticsEmpty v-if="unavailable || !period || !asOf || !firstOrderOn || !points || !profile" :unavailable="unavailable" />

        <template v-else>
            <div class="flex flex-wrap items-center gap-2">
                <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare />
            </div>

            <FigureTrendCard
                :previous-label="comparisonLegend(period)"
                :title="__('Tier Trend')"
                :figures="trendFigures"
                :points="trendPoints"
                :label-steps="intervalSteps(period.interval)"
                :empty="__('No points in the chosen dates.')"
                data-test="tier-trend"
            />
        </template>

        <Panel :title="__('Profile')" data-test="tier-profile">
            <dl ref="profileList" class="review-box">
                <div v-for="[key, label, value] in profileRows" :key="key" class="review-row" :data-test="`tier-row-${key}`">
                    <dt>{{ label }}</dt>
                    <dd :title="key === 'liability' ? liabilityTip : undefined">{{ value }}</dd>
                </div>
            </dl>
        </Panel>
    </CdpLayout>
</template>
