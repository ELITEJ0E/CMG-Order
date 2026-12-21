<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { Link, router, usePage } from '@inertiajs/vue3';
import { IconChevronRight } from '@tabler/icons-vue';
import { computed, useTemplateRef } from 'vue';
import { tierColor } from '@/analytics';
import { changeOf } from '@/change';
import type { Better } from '@/change';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import RecordLink from '@/components/list/RecordLink.vue';
import EmptyCard from '@/components/page/EmptyCard.vue';
import KpiCard from '@/components/page/KpiCard.vue';
import Panel from '@/components/page/Panel.vue';
import { figureCell, textCell } from '@/exportCells';
import { __, formatDate, formatMoney, formatNumber, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { comparisonLine, periodSearch } from '@/periodScope';
import { openRecord } from '@/records';
import type { AnalyticsBase, LoyaltyFigure, LoyaltyPoints, LoyaltyTerms, LoyaltyTierRow, SharedProps } from '@/types/cdp';

/**
 * Loyalty Performance (slice 12, D2, D16; CDP hi-fi `rewards.html`): the points issued, used, expired and outstanding
 * and their liability against the period before, each card opening its figure's page (CDP v1.1 gaps W10, LR-1,
 * `Loyalty/Measure.vue`); the points in and out in the chosen dates; and the Members, their
 * sales and their points by tier, each tier's row opening its page (HITL 3 group C, C1). Totals only, never a Member.
 * In the page's Excel export each card's table is its sheet.
 */
const props = defineProps<
    AnalyticsBase & {
        enabled: boolean;
        /** Loyalty Rules, for loyalty.configure. */
        settingsHref: string | null;
        /** Whether any Member has earned or spent a point yet; sent while the programme is on. */
        pointsActivity?: boolean;
        terms?: LoyaltyTerms;
        points?: LoyaltyPoints;
        tiers?: LoyaltyTierRow[];
    }
>();

const page = usePage<SharedProps>();

type Card = { key: LoyaltyFigure; label: string; tooltip: string; value: string; better: Better; now: number; was: number | null; stock: boolean };

const cards = computed(() => {
    if (!props.points || !props.terms || !props.period) {
        return [];
    }

    const { now, was, before, series } = props.points;
    const query = periodSearch(props.period.query);
    const against = comparisonLine(props.period);
    const flowsNote = __('in the chosen dates');
    const stocksNote = __('on :date', { date: formatDate(props.period.end) });
    const rate = __(':money per :points points', { money: formatMoney(props.terms.redemptionUnit, 'MYR'), points: formatNumber(props.terms.redemptionPoints) });
    const list: Card[] = [
        {
            key: 'issued',
            label: __('Points Issued'),
            tooltip: __('Points Members earned in the chosen dates: on their orders, order changes and profile offers.'),
            value: formatNumber(now.issued),
            better: 'higher',
            now: now.issued,
            was: was?.issued ?? null,
            stock: false,
        },
        {
            key: 'used',
            label: __('Points Used'),
            tooltip: __('Points Members spent in the chosen dates, as a cash discount or on a Reward, less what refunds and voids gave back.'),
            value: formatNumber(now.used),
            better: 'higher',
            now: now.used,
            was: was?.used ?? null,
            stock: false,
        },
        {
            key: 'expired',
            label: __('Points Expired'),
            tooltip: __('Points that reached their expiry in the chosen dates without being spent.'),
            value: formatNumber(now.expired),
            better: 'lower',
            now: now.expired,
            was: was?.expired ?? null,
            stock: false,
        },
        {
            key: 'outstanding',
            label: __('Points Outstanding'),
            tooltip: __('Points Members held at the end of :date: earned and not yet spent or expired.', { date: formatDate(props.period.end) }),
            value: formatNumber(now.outstanding),
            better: 'lower',
            now: now.outstanding,
            was: before?.outstanding ?? null,
            stock: true,
        },
        {
            key: 'liability',
            label: __('Estimated Liability'),
            tooltip: props.terms.pointsToCash
                ? __('What the outstanding points would take off bills if Members spent them all, at :rate, the programme\'s rate now.', { rate })
                : __('What the outstanding points would take off bills at :rate. Points-to-cash is off, so Members can\'t spend them as cash yet.', { rate }),
            value: formatMoney(now.liability, 'MYR'),
            better: 'lower',
            now: now.liability,
            was: before?.liability ?? null,
            stock: true,
        },
    ];

    // Each card opens its figure's page over the same dates (LR-1).
    const slugs: Record<LoyaltyFigure, string> = {
        issued: 'points-issued',
        used: 'points-used',
        expired: 'points-expired',
        outstanding: 'points-outstanding',
        liability: 'estimated-liability',
    };

    return list.map((card) => ({
        ...card,
        href: `/loyalty/performance/${slugs[card.key]}${query}`,
        change: changeOf(card.now, card.was, { better: card.better }),
        against,
        note: card.stock ? stocksNote : flowsNote,
        spark: series[card.key],
    }));
});

/**
 * Points In and Out: each flow on a bar of its size, and its share of the points issued. A row opens its figure's page
 * over the same dates, net change Points Outstanding's (v1.1 `rewards.html`, LR-2); staff changes have none.
 */
const flows = computed(() => {
    if (!props.points || !props.period) {
        return [];
    }

    const { issued, used, expired, adjusted, opening, outstanding } = props.points.now;
    const net = outstanding - opening;
    const rows = [
        { key: 'issued', label: __('Points Issued'), points: issued, signed: false, total: false, page: 'points-issued' },
        { key: 'used', label: __('Points Used'), points: used, signed: false, total: false, page: 'points-used' },
        { key: 'expired', label: __('Points Expired'), points: expired, signed: false, total: false, page: 'points-expired' },
        ...(adjusted !== 0 ? [{ key: 'adjusted', label: __('Added or Taken by Staff'), points: adjusted, signed: true, total: false, page: null }] : []),
        { key: 'net', label: __('Net Change in Points Outstanding'), points: net, signed: true, total: true, page: 'points-outstanding' },
    ];
    const query = periodSearch(props.period.query);
    const largest = Math.max(1, ...rows.map((row) => Math.abs(row.points)));

    return rows.map((row) => ({
        ...row,
        href: row.page === null ? null : `/loyalty/performance/${row.page}${query}`,
        bar: Math.abs(row.points) / largest,
        value: row.signed && row.points > 0 ? `+${formatNumber(row.points)}` : formatNumber(row.points),
        share: row.key === 'issued' || issued === 0 ? '' : formatShare(row.points / issued),
    }));
});

/** A tier the programme no longer has is grey; the programme's run light to dark, lowest to highest. */
const programmeTiers = computed(() => (props.tiers ?? []).filter((tier) => tier.multiplierBp !== null).length);

function swatch(index: number, tier: LoyaltyTierRow): string {
    return tier.multiplierBp === null ? 'var(--axis)' : tierColor(index, programmeTiers.value);
}

type TierShare = 'members' | 'sales' | 'points';

const totals = computed(() => {
    const tiers = props.tiers ?? [];
    const sum = (key: TierShare) => tiers.reduce((total, tier) => total + tier[key], 0);

    return { members: sum('members'), sales: sum('sales'), points: sum('points') };
});

const share = (tier: LoyaltyTierRow, key: TierShare): number | null => (totals.value[key] === 0 ? null : tier[key] / totals.value[key]);

/** The three 100% bars over the table, highest tier first, as the prototype draws them. */
const bars = computed(() => {
    const tiers = (props.tiers ?? []).map((tier, index) => ({ tier, color: swatch(index, tier) })).reverse();

    return ([
        ['members', __('Members')],
        ['sales', __('Member Sales')],
        ['points', __('Points Outstanding')],
    ] as const).map(([key, label]) => ({
        key,
        label,
        parts: tiers.filter(({ tier }) => tier[key] > 0).map(({ tier, color }) => ({ key: tier.key, label: tier.label, width: (share(tier, key) ?? 0) * 100, color })),
        text: tiers.map(({ tier }) => `${tier.label} ${formatShare(share(tier, key) ?? 0)}`).join(', '),
    }));
});

/**
 * The table runs highest tier first, as the bars. A row opens the tier's page as its slide-in (`tier.html`); a tier
 * the programme no longer has has none.
 */
const tierRows = computed(() =>
    (props.tiers ?? []).map((tier, index) => ({ tier, color: swatch(index, tier), href: tier.multiplierBp === null ? null : `/loyalty/tiers/${tier.key}${periodSearch(props.period?.query ?? {})}` })).reverse(),
);

const anyOpens = computed(() => tierRows.value.some((row) => row.href !== null));

function openTier(href: string | null, event: MouseEvent): void {
    if (href === null || (event.target as HTMLElement).closest('a, button') || window.getSelection()?.toString()) {
        return;
    }

    openRecord(href, { opener: (event.currentTarget as HTMLElement).querySelector<HTMLElement>('a[href]') });
}

function openFlow(href: string | null, event: MouseEvent): void {
    if (href === null || (event.target as HTMLElement).closest('a, button') || window.getSelection()?.toString()) {
        return;
    }

    router.visit(href);
}

const shareText = (value: number | null): string => (value === null ? '—' : formatShare(value));

const flowTable = useTemplateRef<HTMLElement>('flowTable');
const tierTable = useTemplateRef<HTMLElement>('tierTable');

useExportSection(
    () => ({
        columns: [__('Flow'), __('Points'), __('Share of Issued')],
        rows: flows.value.map((row) => [textCell(row.label), figureCell(row.value), figureCell(row.share)]),
    }),
    () => flowTable.value,
);
useExportSection(
    () => ({
        columns: [__('Tier'), __('Members'), __('Share of Sales'), __('Points'), __('Share of Points')],
        rows: tierRows.value.map(({ tier }) => [
            textCell(tier.label),
            figureCell(formatNumber(tier.members)),
            figureCell(shareText(share(tier, 'sales'))),
            figureCell(formatNumber(tier.points)),
            figureCell(shareText(share(tier, 'points'))),
        ]),
    }),
    () => tierTable.value,
);
</script>

<template>
    <CdpLayout :title="__('Loyalty Performance')">
        <Panel v-if="!enabled">
            <div class="empty-state" data-test="loyalty-off">
                <b>{{ __('Loyalty is off for :tenant', { tenant: page.props.auth.tenantName ?? '' }) }}</b>
                <p>{{ __('Turn the programme on to see its points and tiers here.') }}</p>
                <Link v-if="settingsHref" :href="settingsHref" class="page-btn page-btn--sm" data-test="loyalty-settings-link">{{ __('Loyalty Rules') }}</Link>
            </div>
        </Panel>

        <!-- On, but no Member has earned a point yet (v1.1 `rewards.html`'s empty): the way on is the rules. -->
        <EmptyCard
            v-else-if="!unavailable && pointsActivity === false"
            :title="__('No points activity yet')"
            :line="__('Loyalty Performance fills in once members earn points.')"
            :action="settingsHref ? { label: __('Set Up Loyalty Rules'), href: settingsHref } : null"
            data-test="loyalty-no-points"
        />

        <AnalyticsEmpty v-else-if="unavailable || !period || !asOf || !firstOrderOn || !points || !terms" :unavailable="unavailable" />

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare />

            <div class="@container">
                <div class="kpi-grid" data-test="kpis">
                    <KpiCard
                        v-for="card in cards"
                        :key="card.key"
                        :label="card.label"
                        :tooltip="card.tooltip"
                        :value="card.value"
                        :change="card.change"
                        :against="card.against"
                        :note="card.note"
                        :spark="card.spark"
                        :href="card.href"
                        :data-test="`kpi-${card.key}`"
                    />
                </div>
            </div>

            <div class="@container">
                <div class="panel-pair">
                    <Panel :title="__('Points In and Out')" :description="__('Points issued, used and expired in the chosen dates')">
                        <div class="data-tbl-wrap">
                            <table ref="flowTable" class="data-tbl flow-tbl" data-test="flows">
                                <thead>
                                    <tr>
                                        <th>{{ __('Flow') }}</th>
                                        <th class="r">{{ __('Points') }}</th>
                                        <th class="r">{{ __('Share of Issued') }}</th>
                                        <th class="flow-tbl-go"><span class="sr-only">{{ __('Open') }}</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="row in flows"
                                        :key="row.key"
                                        :class="{ 'flow-tbl-total': row.total, 'data-tbl-opens': row.href }"
                                        :data-test="`flow-${row.key}`"
                                        @click="openFlow(row.href, $event)"
                                    >
                                        <td>
                                            <span class="data-tbl-bln">
                                                <span class="data-tbl-bar" :style="{ width: `${row.bar * 100}%` }" aria-hidden="true" />
                                                <Link v-if="row.href" :href="row.href" class="data-tbl-nm" :data-test="`flow-link-${row.key}`">{{ row.label }}</Link>
                                                <span v-else class="data-tbl-nm">{{ row.label }}</span>
                                            </span>
                                        </td>
                                        <td class="r tabular-nums">{{ row.value }}</td>
                                        <td class="r tabular-nums">{{ row.share }}</td>
                                        <td class="flow-tbl-go"><IconChevronRight v-if="row.href" aria-hidden="true" /></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </Panel>

                    <Panel :title="__('Members and Points by Tier')" :description="__('Members, member sales and points outstanding, each split across the tiers')">
                        <div class="tier-bars">
                            <template v-for="bar in bars" :key="bar.key">
                                <span class="tier-bars-l">{{ bar.label }}</span>
                                <div class="dist-bar" role="img" :aria-label="`${bar.label}: ${bar.text}`" :data-test="`tier-bar-${bar.key}`">
                                    <i v-for="part in bar.parts" :key="part.key" :style="{ width: `${part.width}%`, background: part.color }" :title="`${part.label}: ${formatShare(part.width / 100)}`" />
                                </div>
                            </template>
                        </div>
                        <div class="data-tbl-wrap">
                            <table ref="tierTable" class="data-tbl tier-tbl" data-test="tiers">
                                <thead>
                                    <tr>
                                        <th>{{ __('Tier') }}</th>
                                        <th class="r">{{ __('Members') }}</th>
                                        <th class="r">{{ __('Share of Sales') }}</th>
                                        <th class="r">{{ __('Points') }}</th>
                                        <th class="r">{{ __('Share of Points') }}</th>
                                        <th v-if="anyOpens" class="tier-tbl-go"><span class="sr-only">{{ __('Open') }}</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="{ tier, color, href } in tierRows"
                                        :key="tier.key"
                                        :class="{ 'data-tbl-opens': href }"
                                        :data-test="`tier-${tier.key}`"
                                        @click="openTier(href, $event)"
                                    >
                                        <td>
                                            <span class="dist-tbl-name">
                                                <i :style="{ background: color }" aria-hidden="true" />
                                                <RecordLink v-if="href" :href="href" :name="tier.label" :data-test="`tier-link-${tier.key}`">{{ tier.label }}</RecordLink>
                                                <template v-else>{{ tier.label }}</template>
                                            </span>
                                        </td>
                                        <td class="r tabular-nums" data-test="members">{{ formatNumber(tier.members) }}</td>
                                        <td class="r tabular-nums">{{ shareText(share(tier, 'sales')) }}</td>
                                        <td class="r tabular-nums">{{ formatNumber(tier.points) }}</td>
                                        <td class="r tabular-nums">{{ shareText(share(tier, 'points')) }}</td>
                                        <td v-if="anyOpens" class="tier-tbl-go"><IconChevronRight v-if="href" aria-hidden="true" /></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </Panel>
                </div>
            </div>
        </template>
    </CdpLayout>
</template>
