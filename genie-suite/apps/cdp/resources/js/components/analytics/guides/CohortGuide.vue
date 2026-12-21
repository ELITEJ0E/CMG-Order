<script setup lang="ts">
import { computed } from 'vue';
import { __, formatNumber, formatPercent, formatShortMonth, formatYearMonth } from '@/i18n';
import type { JoinCohort } from '@/types/cdp';
import GuideLook from './GuideLook.vue';

/**
 * How to Read the Cohort Retention Analysis (CDP hi-fi v1.0 `cohortGuide`): the card's three oldest cohorts at
 * Months 1 to 4, three times over, lit along a row, down a column and on a diagonal, coloured on the card's own heat
 * bins. The CDP's cohorts are the Members who joined each month, and a cell is the share who visited that many months
 * after, so the guide says joined and visited where the prototype says first bought and bought again.
 */
const props = defineProps<{
    cohorts: JoinCohort[];
}>();

const AFTER = [1, 2, 3, 4];
const LIT: ((row: number, after: number) => boolean)[] = [(row) => row === 0, (_, after) => after === 1, (row, after) => row + after === 4];
const CAPTIONS = [__('Along a row'), __('Down a column'), __('On a diagonal')];

const rows = computed(() => props.cohorts.slice(0, 3));

function bin(share: number): number {
    return share < 0.2 ? 1 : share < 0.3 ? 2 : share < 0.4 ? 3 : 4;
}

/**
 * The oldest cohort with a Month 1, as the card's first row reads: one whose Month 1 is over (it has reached Month 2)
 * when there is one, else one still in it, said as so far.
 */
const now = computed(() => {
    const cohort = props.cohorts.find((row) => row.months[1] && row.months[2]) ?? props.cohorts.find((row) => row.months[1]);
    const month1 = cohort?.months[1];

    return cohort && month1
        ? { soFar: !cohort.months[2], words: { members: formatNumber(cohort.members), month: formatYearMonth(cohort.month), share: formatPercent(month1.share) } }
        : null;
});

</script>

<template>
    <p class="gq">{{ __('How many Members come back in the months after they join.') }}</p>
    <div class="gm" data-test="guide-sketch">
        <div class="gcs">
            <div v-for="(lit, grid) in LIT" :key="grid">
                <div class="gcg">
                    <div class="gc"><span class="gn">{{ grid + 1 }}</span></div>
                    <div v-for="after in AFTER" :key="after" class="gh">{{ __('m:month', { month: after }) }}</div>
                    <template v-for="(cohort, row) in rows" :key="cohort.month">
                        <div class="gc">{{ grid === 0 ? formatShortMonth(cohort.month) : '' }}</div>
                        <div
                            v-for="after in AFTER"
                            :key="after"
                            class="gcv"
                            :class="cohort.months[after] ? (lit(row, after) ? 'gcl' : `cohort-cell--${bin(cohort.months[after]!.share)}`) : 'gce'"
                        >
                            {{ cohort.months[after] ? Math.round(cohort.months[after]!.share * 100) : '' }}
                        </div>
                    </template>
                </div>
                <div class="gcap">{{ CAPTIONS[grid] }}</div>
            </div>
        </div>
    </div>
    <p class="gnote"><span class="gn">1</span>{{ __('Along a row: one group, month by month.') }}</p>
    <p class="gnote"><span class="gn">2</span>{{ __('Down a column: every group at the same age.') }}</p>
    <p class="gnote"><span class="gn">3</span>{{ __('On a diagonal: every group in the same calendar month.') }}</p>

    <template v-if="now">
        <h3>{{ __('Right Now') }}</h3>
        <p data-test="guide-now">
            <template v-if="now.soFar">
                {{ __('Of the :members who joined in :month, :share have visited again the next month so far.', now.words) }}
            </template>
            <template v-else>{{ __('Of the :members who joined in :month, :share visited again the next month.', now.words) }}</template>
        </p>
    </template>

    <GuideLook :good="__('Month 1 holds or rises on newer rows.')" :watch="__('Month 1 falls on newer rows.')" />

    <h3>{{ __('What You Can Do') }}</h3>
    <p>{{ __('Message new Members in their first month, before most stop.') }}</p>

    <details class="gfold">
        <summary>{{ __("How It's Counted") }}</summary>
        <p>
            {{
                __(
                    'A cohort is every Member who joined in that month. Each Month column is the share of them who visited that many months after joining.',
                )
            }}
        </p>
        <p>
            {{
                __(
                    'A share can rise later, since skipping a month is not leaving. Darker cells are higher shares. A whole diagonal rising points to something in that month, such as a promotion. Cells marked * are in a month not finished yet.',
                )
            }}
        </p>
        <p>{{ __('The table covers the latest 12 months, whatever the dates.') }}</p>
    </details>
</template>
