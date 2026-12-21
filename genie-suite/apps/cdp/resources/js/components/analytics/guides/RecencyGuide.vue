<script setup lang="ts">
import { computed } from 'vue';
import { STAGE_RULE, stageCadence, stageColor, stageDays, VISITED_STAGES } from '@/analytics';
import { __, formatDate, formatNumber, formatShare } from '@/i18n';
import { stageLabel } from '@/segments';
import type { LifecycleStageRow } from '@/types/cdp';
import GuideLook from './GuideLook.vue';

/**
 * How to Read the Recency Distribution (CDP hi-fi v1.0 `recencyGuide`), one guide wherever it opens (Member Trends'
 * card and the Recency Distribution page): the bands as the card counts them on the last day of the dates, then the
 * stage rule in plain words, with the CDP's own numbers (`STAGE_RULE`): the usual gap is a median of days visited,
 * 14 days stands in until a second day visited, and 180 days quiet is Dormant whatever the gap.
 */
const props = defineProps<{
    stages: LifecycleStageRow[];
    /** The last day of the dates. */
    day: string;
    /** Opened on the Recency Distribution page, where each band has its Save as Segment. */
    onPage?: boolean;
}>();

const [twice] = STAGE_RULE.multiples;

const bands = computed(() => {
    const rows = VISITED_STAGES.map((key) => props.stages.find((row) => row.key === key) ?? { key, members: 0 });
    const top = Math.max(1, ...rows.map((row) => row.members));

    return rows.map((row) => ({ key: row.key, members: row.members, bar: row.members / top }));
});

const total = computed(() => bands.value.reduce((sum, band) => sum + band.members, 0));
const members = (key: string) => bands.value.find((band) => band.key === key)?.members ?? 0;
const GAPS = [7, 30, STAGE_RULE.standIn];
</script>

<template>
    <p class="gq">{{ __('Who is still visiting, and who is drifting away.') }}</p>
    <div class="gm" data-test="guide-sketch">
        <div class="gr gh">
            <div>{{ __('Band') }}</div>
            <div><span class="gn">1</span>{{ __('Cadence') }}</div>
            <div class="gv"><span class="gn">2</span>{{ __('Members') }}</div>
        </div>
        <div v-for="band in bands" :key="band.key" class="gr">
            <div class="gb">
                <span class="gbar" :style="{ width: `max(6px, ${(band.bar * 100).toFixed(1)}%)` }" />
                <span class="gdot" :style="{ background: stageColor(band.key) }" />
                <span class="gname">{{ stageLabel(band.key) }}</span>
            </div>
            <div><span class="gpill">{{ stageCadence(band.key) }}</span></div>
            <div class="gv">{{ formatNumber(band.members) }}</div>
        </div>
    </div>
    <p class="gnote"><span class="gn">1</span>{{ __('Cadence counts usual gaps with no Visit: :times× is :word.', { times: twice, word: __('two') }) }}</p>
    <p class="gnote"><span class="gn">2</span>{{ __('Members in the band on the last day of your dates.') }}</p>

    <h3>{{ __('Usual Gap') }}</h3>
    <p>{{ __('How often each Member normally visits.') }}</p>
    <div class="gt">
        <div v-for="gap in [7, 30]" :key="gap">
            {{ __('Visits every :days days', { days: gap }) }}<br />
            <b>{{ __('Lapsing from day :day', { day: twice * gap + 1 }) }}</b>
        </div>
    </div>

    <h3>{{ __('Right Now') }}</h3>
    <p data-test="guide-now">
        {{
            __('On :day, :share of Members were Active and :lapsing were Lapsing.', {
                day: formatDate(day),
                share: formatShare(total === 0 ? 0 : members('active') / total),
                lapsing: formatNumber(members('lapsing')),
            })
        }}
    </p>

    <GuideLook :good="__('Active holds or grows.')" :watch="__('Lapsing and At Risk grow while Active shrinks.')" />

    <h3>{{ __('What You Can Do') }}</h3>
    <p>
        {{
            onPage
                ? __('Lapsing Members are the cheapest to win back. Save their band as a Segment to message them.')
                : __('Lapsing Members are the cheapest to win back. Open the Recency Distribution to save their band as a Segment and message them.')
        }}
    </p>

    <details class="gfold">
        <summary>{{ __("How It's Counted") }}</summary>
        <p>
            {{
                __(
                    'A Member\'s usual gap is the median number of days between their own days visited. Until they have visited on two days, :standIn days stands in. The gap is held between :min and :max days, and anyone with no Visit for over :dormant days is Dormant.',
                    { standIn: STAGE_RULE.standIn, min: STAGE_RULE.minGap, max: STAGE_RULE.maxGap, dormant: STAGE_RULE.dormantAfter },
                )
            }}
        </p>
        <p class="gsub">{{ __('Days with no Visit, by usual gap') }}</p>
        <table class="gtab">
            <thead>
                <tr>
                    <th>{{ __('Band') }}</th>
                    <th class="n">{{ __('Every 7 Days') }}</th>
                    <th class="n">{{ __('Every 30 Days') }}</th>
                    <th class="n">{{ __('One Day Visited') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="band in bands" :key="band.key">
                    <td>
                        <b>{{ stageLabel(band.key) }}</b>
                    </td>
                    <td v-for="gap in GAPS" :key="gap" class="n">{{ stageDays(band.key, gap) }}</td>
                </tr>
            </tbody>
        </table>
        <p>
            {{
                __(
                    'On the Recency Distribution page, the chart opens on Times usual gap, so the band lines fall at 2×, 3× and 4× for everyone. Switch it to Days for plain days since the last Visit.',
                )
            }}
        </p>
    </details>
</template>
