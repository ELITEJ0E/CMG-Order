<script setup lang="ts">
import { computed } from 'vue';
import { __, formatDate, formatNumber, formatShare } from '@/i18n';
import type { LifecycleTrends } from '@/types/cdp';
import GuideLook from './GuideLook.vue';

/**
 * How to Read the Acquisition Funnel (CDP hi-fi v1.0 `acqGuide`): with the Mobile App the funnel ends with App Users
 * and the guide reads them too (HITL 14); without it, at Unique Members. On Member Trends its What You Can Do points at
 * the funnel's own page; on that page (`onPage`) at the outlet ranking, and it says how the changes the page shows are
 * read.
 */
const props = defineProps<{
    funnel: LifecycleTrends['funnel'];
    start: string;
    end: string;
    onPage?: boolean;
}>();

const memberShare = computed(() => (props.funnel.orders === 0 ? 0 : props.funnel.memberOrders / props.funnel.orders));
const app = computed(() => props.funnel.appUsers !== null);
const appShare = computed(() => (props.funnel.members === 0 ? 0 : (props.funnel.appUsers ?? 0) / props.funnel.members));
const groups = computed(() => [
    {
        label: __('Orders'),
        badge: null,
        rows: [
            { badge: 1, name: __('Total Orders'), count: props.funnel.orders, share: 1 },
            { badge: 2, name: __('Member Orders'), count: props.funnel.memberOrders, share: memberShare.value },
        ],
    },
    {
        label: __('Members'),
        badge: 3,
        rows: [
            { badge: null, name: __('Unique Members'), count: props.funnel.members, share: 1 },
            ...(app.value ? [{ badge: null, name: __('App Users'), count: props.funnel.appUsers ?? 0, share: appShare.value }] : []),
        ],
    },
]);
</script>

<template>
    <p class="gq">{{ app ? __('How many orders come from Members, and how many Members use the app.') : __('How many of your orders come from Members.') }}</p>
    <div class="gm" data-test="guide-sketch">
        <template v-for="(group, index) in groups" :key="group.label">
            <div class="gfgl" :class="{ gfsep: index > 0 }"><span v-if="group.badge" class="gn">{{ group.badge }}</span>{{ group.label }}</div>
            <div v-for="row in group.rows" :key="row.name" class="gfr">
                <div class="gfrh">
                    <span><span v-if="row.badge" class="gn">{{ row.badge }}</span>{{ row.name }}</span>
                    <b>{{ formatNumber(row.count) }}</b>
                </div>
                <div class="gft"><i :style="{ width: `${Math.max(row.share * 100, 0.5).toFixed(1)}%` }" /></div>
            </div>
        </template>
    </div>
    <p class="gnote"><span class="gn">1</span>{{ __('Each bar is a share of the first step in its group.') }}</p>
    <p class="gnote">
        <span class="gn">2</span>{{ __(':share of orders carried a mobile number or email, which links them to a Member.', { share: formatShare(memberShare) }) }}
    </p>
    <p class="gnote"><span class="gn">3</span>{{ __('From here the count is people. A Member who ordered five times counts once.') }}</p>

    <h3>{{ __('Right Now') }}</h3>
    <p data-test="guide-now">
        {{
            app
                ? __('From :start to :end, :share of orders came from Members, and :app of those Members used the app.', {
                      start: formatDate(start),
                      end: formatDate(end),
                      share: formatShare(memberShare),
                      app: formatShare(appShare),
                  })
                : __('From :start to :end, :share of orders came from Members.', { start: formatDate(start), end: formatDate(end), share: formatShare(memberShare) })
        }}
    </p>

    <GuideLook :good="__('Member share of orders rises.')" :watch="__('Member share of orders falls.')" />

    <h3>{{ __('What You Can Do') }}</h3>
    <p data-test="guide-do">
        {{
            onPage
                ? app
                    ? __('Read the outlet ranking from the bottom: those outlets link the fewest orders to Members. Tap Members in the funnel to rank them by App Use instead.')
                    : __('Read the outlet ranking from the bottom: those outlets link the fewest orders to Members.')
                : __('Open the funnel to find outlets that link the fewest orders to Members.')
        }}
    </p>

    <details class="gfold">
        <summary>{{ __("How It's Counted") }}</summary>
        <p>
            {{
                __(
                    'Total Orders counts every order in your dates, guests included. Member Orders are orders that carried a mobile number or email. Unique Members counts each Member once, however often they ordered.',
                )
            }}
            <template v-if="app">{{ __('App Users are those Members who signed in to the app, or used it signed in, at least once in the dates.') }}</template>
        </p>
        <p v-if="onPage">{{ __('Changes compare with the period before, and rate changes are in points.') }}</p>
    </details>
</template>
