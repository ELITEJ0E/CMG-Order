<script setup lang="ts">
import { Card } from '@genie/ui/components/card';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { Link, usePage } from '@inertiajs/vue3';
import { IconChartPie, IconMenu2, IconPhoto, IconSend, IconSpeakerphone, IconTicket, IconUpload } from '@tabler/icons-vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import { memberTrendCards } from '@/analytics';
import { campaignCard } from '@/campaignCards';
import type { CampaignHeadline } from '@/campaignCards';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import OutletFilter from '@/components/analytics/OutletFilter.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import ComingUp from '@/components/home/ComingUp.vue';
import JumpBackIn from '@/components/home/JumpBackIn.vue';
import KpiCard from '@/components/page/KpiCard.vue';
import { contributionCard } from '@/contribution';
import { __, formatLongDate } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { withPeriod } from '@/periodScope';
import type { AnalyticsBase, CalendarEvent, ContributionFigures, HomeShortcut, LifecycleStageRow, OutletChoice, RecentRecord, SharedProps } from '@/types/cdp';

/**
 * Home (CDP hi-fi v1.0 `home.html`; HITL 3 group A, A5): a greeting with the shortcuts the person may use, then the
 * figures a marketing head checks each week, each its module's own card: Active Members and Lapsing (Member Trends,
 * brand-wide, saying so when outlets are picked), Member Share of Sales (Member Contribution, at the outlets picked)
 * and Overall ROI (Campaign Performance, brand-wide; v1.1 `home.html`). Then Coming Up and Jump Back In, side by side.
 */
const props = defineProps<
    AnalyticsBase & {
        /** The Malaysian day, as the Tenants trade. */
        today: string;
        shortcuts: HomeShortcut[];
        /** Over five weeks from this week's Monday. */
        events: CalendarEvent[];
        /** The records the person opened last, newest first. */
        recent: RecentRecord[];
        outlets?: OutletChoice;
        stages?: LifecycleStageRow[];
        contribution?: ContributionFigures;
        campaigns?: CampaignHeadline;
    }
>();

const page = usePage<SharedProps>();

// ---- The greeting: the day, then hello by the person's own clock, with their first name.

const greeting = computed(() => {
    const hour = new Date().getHours();
    const name = page.props.auth.user?.name.trim().split(/\s+/)[0] ?? '';
    const hello = hour < 12 ? __('Good morning') : hour < 18 ? __('Good afternoon') : __('Good evening');

    return name === '' ? hello : __(':hello, :name', { hello, name });
});

// ---- The shortcuts: each in its record type's colour, the first three on the card, every one in All Shortcuts.

type Shortcut = { key: HomeShortcut; label: string; description: string; href: string; tile: string; icon: Component };

const SHORTCUTS = computed<Record<HomeShortcut, Shortcut>>(() => ({
    campaign: {
        key: 'campaign',
        label: __('New Campaign'),
        description: __('Message members with an offer, once or on a schedule'),
        href: '/campaigns/create',
        tile: 'camp',
        icon: IconSpeakerphone,
    },
    voucher: {
        key: 'voucher',
        label: __('New Voucher'),
        description: __('Make an offer members can use at the counter or online'),
        href: '/vouchers/create',
        tile: 'vch',
        icon: IconTicket,
    },
    segment: {
        key: 'segment',
        label: __('New Segment'),
        description: __('Group members by what they do, to message or compare'),
        href: '/segments/create',
        tile: 'seg',
        icon: IconChartPie,
    },
    broadcast: {
        key: 'broadcast',
        label: __('Add Broadcast'),
        description: __("Send a running campaign's message again, to the same or more members"),
        href: '/campaigns',
        tile: 'camp',
        icon: IconSend,
    },
    banner: {
        key: 'banner',
        label: __('New Banner or Pop-up'),
        description: __('Put a banner or pop-up in the Mobile App or Mini Program'),
        href: '/content/create',
        tile: 'banner',
        icon: IconPhoto,
    },
    // Neutral, as the prototype's: an import is no record type of its own.
    import: {
        key: 'import',
        label: __('Import Members'),
        description: __('Add members, consent and opening balances from a file'),
        href: '/members/imports/create',
        tile: 'more',
        icon: IconUpload,
    },
}));

const FREQUENT: HomeShortcut[] = ['campaign', 'voucher', 'segment'];

const frequent = computed(() => props.shortcuts.filter((key) => FREQUENT.includes(key)).map((key) => SHORTCUTS.value[key]));
const also = computed(() => props.shortcuts.filter((key) => !FREQUENT.includes(key)).map((key) => SHORTCUTS.value[key]));

const allOpen = ref(false);

// ---- The figures: the modules' own cards, in the prototype's order.

const cards = computed(() => {
    const { period, stages, contribution, campaigns } = props;

    if (!period || !stages || !contribution || !campaigns) {
        return [];
    }

    const picked = props.outlets?.picked;
    const lifecycle = memberTrendCards(period, stages, null, picked);

    return [lifecycle.active, contributionCard('share', contribution, period, picked), lifecycle.lapsing, campaignCard('roi', campaigns, period, picked)].filter(
        (card) => card !== undefined,
    );
});

// ---- Coming Up and Jump Back In: a Voucher's or a Segment's page opens over the dates Home shows (`withPeriod`).

const periodQuery = computed(() => props.period?.query ?? null);
const comingUp = computed(() => props.events.map((event) => (event.href === null ? event : { ...event, href: withPeriod(event.href, periodQuery.value) })));
const jumpBackIn = computed(() => props.recent.map((record) => ({ ...record, href: withPeriod(record.href, periodQuery.value) })));
</script>

<template>
    <CdpLayout :title="__('Home')">
        <Card class="midfi-surface home-greet" data-test="home-greeting">
            <div class="home-greet-l">
                <span class="home-greet-date">{{ formatLongDate(today) }}</span>
                <span class="home-greet-hi">{{ greeting }}</span>
            </div>
            <div v-if="shortcuts.length > 0" class="home-greet-r">
                <Link v-for="shortcut in frequent" :key="shortcut.key" :href="shortcut.href" class="home-sc" :data-test="`shortcut-${shortcut.key}`">
                    <span :class="['id-tile', 'id-tile--xl', `id-tile--${shortcut.tile}`]" aria-hidden="true"><component :is="shortcut.icon" /></span>
                    <span class="home-sc-t">{{ shortcut.label }}</span>
                </Link>
                <button type="button" class="home-sc" data-test="shortcut-all" @click="allOpen = true">
                    <span class="id-tile id-tile--xl id-tile--more" aria-hidden="true"><IconMenu2 /></span>
                    <span class="home-sc-t">{{ __('All Shortcuts') }}</span>
                </button>
            </div>
        </Card>

        <Dialog v-model:open="allOpen">
            <DialogContent class="sm:max-w-md" data-test="all-shortcuts">
                <DialogHeader>
                    <DialogTitle>{{ __('All Shortcuts') }}</DialogTitle>
                </DialogHeader>
                <div v-for="group in [{ key: 'frequent', title: __('Frequently used'), rows: frequent }, { key: 'also', title: __('Also'), rows: also }]" :key="group.key">
                    <template v-if="group.rows.length > 0">
                        <div class="home-sl-h">{{ group.title }}</div>
                        <Link v-for="shortcut in group.rows" :key="shortcut.key" :href="shortcut.href" class="home-sl">
                            <span :class="['id-tile', 'id-tile--lg', `id-tile--${shortcut.tile}`]" aria-hidden="true"><component :is="shortcut.icon" /></span>
                            <span>
                                <b>{{ shortcut.label }}</b>
                                <span>{{ shortcut.description }}</span>
                            </span>
                        </Link>
                    </template>
                </div>
            </DialogContent>
        </Dialog>

        <AnalyticsEmpty v-if="unavailable || !period || !asOf || !firstOrderOn || !outlets || !stages || !contribution || !campaigns" :unavailable="unavailable" />

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare>
                <OutletFilter :choice="outlets" />
            </PeriodPicker>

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
        </template>

        <div class="@container">
            <div class="panel-pair">
                <ComingUp :events="comingUp" :today="today" />
                <JumpBackIn :records="jumpBackIn" />
            </div>
        </div>
    </CdpLayout>
</template>
