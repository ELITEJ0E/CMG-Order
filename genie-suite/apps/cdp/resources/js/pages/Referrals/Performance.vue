<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { Link } from '@inertiajs/vue3';
import { IconArrowDownRight, IconChevronRight } from '@tabler/icons-vue';
import { computed, useTemplateRef } from 'vue';
import { changeOf } from '@/change';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import EmptyCard from '@/components/page/EmptyCard.vue';
import KpiCard from '@/components/page/KpiCard.vue';
import PageBar from '@/components/page/PageBar.vue';
import Panel from '@/components/page/Panel.vue';
import RankTable from '@/components/page/RankTable.vue';
import type { RankRow } from '@/components/page/RankTable.vue';
import TipLabel from '@/components/page/TipLabel.vue';
import { figureCell, textCell } from '@/exportCells';
import { __, formatMoney, formatNumber, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { comparisonLine, periodSearch } from '@/periodScope';
import type { AnalyticsBase, ReferralOverview, ReferralOverviewFigure } from '@/types/cdp';

/**
 * Referral Performance (CDP hi-fi v1.0 `referrals.html`, D5): for the chosen dates, friends who signed up with a code,
 * referrals rewarded, referral Vouchers used and what referred Members spent, against the period before; the funnel
 * from invite to a rewarded first order; and the referrers with the most successful referrals. Before any invite or
 * referral, the prototype's empty card offers the rules.
 */
const props = defineProps<
    AnalyticsBase & {
        hasReferrals: boolean;
        rulesSaved: boolean;
        canEdit: boolean;
        performance: ReferralOverview | null;
    }
>();

const money = (sen: number): string => formatMoney(sen, 'MYR');

type Card = { key: Exclude<ReferralOverviewFigure, 'invites'>; label: string; tooltip: string; value: string; sub: string };

const cards = computed(() => {
    const performance = props.performance;

    if (!performance || !props.period) {
        return [];
    }

    const { now, before, series } = performance;
    const list: Card[] = [
        {
            key: 'signedUp',
            label: __('Signed Up'),
            tooltip: __('Friends who joined in the Mobile App with a code and verified their mobile number, blocked ones included.'),
            value: formatNumber(now.signedUp),
            sub: now.invites === 0 ? '' : __(':invites invites sent', { invites: formatNumber(now.invites) }),
        },
        {
            key: 'successful',
            label: __('Successful Referrals'),
            tooltip: __('Friends who placed a qualifying first order in the chosen dates. Both sides are rewarded.'),
            value: formatNumber(now.successful),
            sub: now.signedUp === 0 ? '' : __(':share of those signed up', { share: formatShare(now.successful / now.signedUp) }),
        },
        {
            key: 'vouchersUsed',
            label: __('Referral Vouchers Used'),
            tooltip: __('Vouchers given as referral rewards that Members used in the chosen dates.'),
            value: formatNumber(now.vouchersUsed),
            sub: '',
        },
        {
            key: 'sales',
            label: __('Sales from Referred Members'),
            tooltip: __('Everything referred Members spent from the day they joined, first order included, after refunds. Blocked referrals are left out.'),
            value: money(now.sales),
            sub: '',
        },
    ];
    const against = comparisonLine(props.period);

    return list.map((card) => ({
        ...card,
        // Each card opens its trend page over the same dates (D5).
        href: figureHref(card.key),
        change: changeOf(now[card.key], before?.[card.key] ?? null, { better: 'higher' }),
        against,
        note: __('in the chosen dates'),
        spark: series[card.key],
    }));
});

/** A figure's trend page, over the chosen dates. */
const SLUGS: Record<ReferralOverviewFigure, string> = {
    invites: 'invites-sent',
    signedUp: 'signed-up',
    successful: 'successful-referrals',
    vouchersUsed: 'referral-vouchers-used',
    sales: 'referred-sales',
};

function figureHref(figure: ReferralOverviewFigure): string {
    return `/referrals/performance/${SLUGS[figure]}${periodSearch(props.period?.query ?? {})}`;
}

const steps = computed(() => {
    const now = props.performance?.now;

    if (!now) {
        return [];
    }

    const first = Math.max(now.invites, now.signedUp, now.successful, 1);
    const list = [
        // Each step opens its figure's page; Invites Sent has no card, so its step is the way in (D5).
        { no: 1, name: __('Invites Sent'), tip: __('Invites members sent to friends from the Mobile App.'), count: now.invites, href: figureHref('invites') },
        { no: 2, name: __('Signed Up'), tip: __('Friends who joined with a code and verified their mobile number.'), count: now.signedUp, href: figureHref('signedUp') },
        { no: 3, name: __('Successful Referrals'), tip: __('Friends who placed a qualifying first order. Both sides are rewarded.'), count: now.successful, href: figureHref('successful') },
    ];

    return list.map((step, index) => {
        const next = list[index + 1];

        return {
            ...step,
            share: step.count / first,
            drop: next === undefined ? null : Math.max(0, step.count - next.count),
            dropWhat: index === 0 ? __('did not sign up') : __('no qualifying first order yet'),
        };
    });
});

const funnel = useTemplateRef<HTMLElement>('funnel');

/** The Referral Funnel in the page's Excel export: each step's count, its share of the largest, and what dropped off. */
useExportSection(
    () => ({
        columns: [__('Step'), __('Count'), __('Share'), __('Dropped Off'), ''],
        rows: steps.value.map((step) => [
            textCell(step.name),
            figureCell(formatNumber(step.count)),
            figureCell(step.share === 1 ? '100%' : formatShare(step.share)),
            figureCell(step.drop === null ? null : formatNumber(step.drop)),
            textCell(step.drop === null ? null : step.dropWhat),
        ]),
    }),
    () => funnel.value,
);

const topRows = computed<RankRow[]>(() => {
    const top = props.performance?.top ?? [];
    const largest = Math.max(...top.map((row) => row.successful), 1);

    return top.map((row) => ({ key: row.key, name: row.name, bar: row.successful / largest, value: formatNumber(row.successful), support: money(row.sales), href: row.href }));
});
</script>

<template>
    <CdpLayout :title="__('Referral Performance')">
        <EmptyCard
            v-if="!hasReferrals"
            :title="__('No referrals yet')"
            :line="__('Referral Performance fills in once members invite friends.')"
            :action="canEdit ? { label: rulesSaved ? __('Referral Rules') : __('Set Up Referral Rules'), href: '/referrals/rules' } : null"
            data-test="no-referrals"
        />

        <template v-else-if="unavailable || !period || !asOf || !firstOrderOn || !performance">
            <PageBar>
                <Link href="/referrals/rules" class="page-btn page-btn--sec">{{ __('Referral Rules') }}<IconChevronRight aria-hidden="true" /></Link>
            </PageBar>
            <AnalyticsEmpty :unavailable="unavailable" />
        </template>

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare>
                <template #actions>
                    <Link href="/referrals/rules" class="page-btn page-btn--sec" data-test="referral-rules">{{ __('Referral Rules') }}<IconChevronRight aria-hidden="true" /></Link>
                </template>
            </PeriodPicker>

            <div class="@container">
                <div class="kpi-grid" data-test="kpis">
                    <KpiCard
                        v-for="card in cards"
                        :key="card.key"
                        :label="card.label"
                        :tooltip="card.tooltip"
                        :value="card.value"
                        :sub="card.sub"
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
                    <Panel :title="__('Referral Funnel')" :description="__('From invite to a rewarded first order, in the chosen dates')" data-test="referral-funnel">
                        <ol ref="funnel" class="step-funnel" role="group" :aria-label="__('Referral Funnel')">
                            <li v-for="step in steps" :key="step.no" class="step-funnel-step">
                                <span class="step-funnel-no" aria-hidden="true">{{ step.no }}</span>
                                <div class="step-funnel-head">
                                    <TipLabel :tip="step.tip">
                                        <Link :href="step.href" class="step-funnel-link" :data-test="`funnel-link-${step.no}`">{{ step.name }}</Link>
                                    </TipLabel>
                                    <span class="step-funnel-figure">
                                        <b class="step-funnel-value" :data-test="`funnel-${step.no}`">{{ formatNumber(step.count) }}</b>
                                    </span>
                                </div>
                                <div class="step-funnel-track">
                                    <i class="step-funnel-bar" :style="{ width: `${step.count === 0 ? 0 : Math.max(step.share * 100, 0.5)}%` }">
                                        <span class="step-funnel-share" :class="step.share >= 0.2 ? 'step-funnel-share--in' : 'step-funnel-share--out'">
                                            {{ step.share === 1 ? '100%' : formatShare(step.share) }}
                                        </span>
                                    </i>
                                </div>
                                <div v-if="step.drop !== null" class="step-funnel-foot">
                                    <p class="step-funnel-drop">
                                        <IconArrowDownRight aria-hidden="true" />
                                        <span><b>{{ formatNumber(step.drop) }}</b> {{ step.dropWhat }}</span>
                                    </p>
                                </div>
                            </li>
                        </ol>
                    </Panel>

                    <Panel :title="__('Top Referrers')" :description="__('By successful referrals in the chosen dates, then their friends\' sales')" data-test="top-referrers">
                        <RankTable v-if="topRows.length > 0" :rows="topRows" :heads="[__('Referrer'), __('Successful'), __('Friends\' Sales')]" />
                        <p v-else class="data-tbl-empty">{{ __('No referrals were rewarded in the chosen dates.') }}</p>
                    </Panel>
                </div>
            </div>
        </template>
    </CdpLayout>
</template>
