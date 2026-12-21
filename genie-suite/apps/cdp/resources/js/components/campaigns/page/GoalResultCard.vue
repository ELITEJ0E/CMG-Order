<script setup lang="ts">
import { computed } from 'vue';
import type { GoalFigure } from '@/campaignPage';
import { changeOf } from '@/change';
import ChangePill from '@/components/page/ChangePill.vue';
import Panel from '@/components/page/Panel.vue';
import { __, formatDecimal, formatMoney, formatMoneyWhole, formatNumber, formatShare } from '@/i18n';

/**
 * Goal Result (`campaign-page.js` goalCard; K6b), first on a Campaign's Overview: what its goal is judged on, as a line
 * under the title, then the figure with its unit. A goal that compares shows the change, and a bar each for before and
 * since; a count shows itself alone. Before the goal has a figure, the card keeps its line and nothing under it.
 */
const props = defineProps<{
    definition: string;
    goal: GoalFigure | null;
    /** A festive Campaign's festival, to name the years it compares. */
    festival?: string | null;
    /** The year of its first day. */
    year: number;
}>();

const goal = computed(() => props.goal);

function figureText(value: number): string {
    switch (goal.value?.unit) {
        case 'average_order':
            return formatMoney(Math.round(value), 'MYR');
        case 'sales_a_week':
        case 'sales_last_year':
            return formatMoneyWhole(value, 'MYR');
        case 'orders_per_member':
            return formatDecimal(value);
        default:
            return formatNumber(Math.round(value));
    }
}

const unit = computed(() => {
    switch (goal.value?.unit) {
        case 'members':
            return __('members');
        case 'units':
            return __('units');
        case 'orders_per_member':
        case 'orders_a_week':
            return __('orders');
        default:
            return '';
    }
});

const lastYear = computed(() => goal.value?.unit === 'sales_last_year');

const labels = computed(() =>
    lastYear.value
        ? props.festival
            ? [__(':festival :year', { festival: props.festival, year: props.year - 1 }), __(':festival :year', { festival: props.festival, year: props.year })]
            : [__('Last Year'), __('This Year')]
        : [__('Before'), __('Since It Started')],
);

const compared = computed(() => {
    const now = goal.value?.figure ?? null;
    const was = goal.value?.before ?? null;

    if (now === null || was === null) {
        return null;
    }

    const diff = now - was;
    const each =
        goal.value?.unit === 'orders_a_week'
            ? __('orders a week')
            : goal.value?.unit === 'orders_per_member'
              ? __('orders per member a month')
              : goal.value?.unit === 'sales_a_week'
                ? __('a week')
                : '';
    const amount = [figureText(Math.abs(diff)), each].filter(Boolean).join(' ');
    const most = Math.max(now, was) || 1;

    return {
        change: changeOf(now, was),
        line: lastYear.value
            ? __(':sign:amount compared with last year', { sign: diff >= 0 ? '+' : '−', amount })
            : __(':sign:amount since it started', { sign: diff >= 0 ? '+' : '−', amount }),
        bars: [
            { key: 'before', label: labels.value[0], value: was, width: (was / most) * 100 },
            { key: 'now', label: labels.value[1], value: now, width: (now / most) * 100 },
        ],
    };
});
</script>

<template>
    <Panel :title="__('Goal Result')" :description="definition" data-test="goal-result">
        <div v-if="goal && goal.figure !== null" class="goalres" :class="{ 'goalres--bars': compared }">
            <div>
                <div>
                    <span class="gv" data-test="goal-figure">{{ figureText(goal.figure) }}</span><span v-if="unit" class="gu">{{ unit }}</span>
                </div>
                <div v-if="compared" class="lift">
                    <ChangePill v-if="compared.change" :change="compared.change" />
                    <span>{{ compared.line }}</span>
                </div>
                <div v-else-if="goal.share != null" class="lift">
                    <span>{{ __(':share of code uses were by new members', { share: formatShare(goal.share) }) }}</span>
                </div>
            </div>
            <div v-if="compared" class="gbars">
                <div v-for="bar in compared.bars" :key="bar.key" class="gb" :class="{ 'gb--now': bar.key === 'now' }">
                    <span>{{ bar.label }}</span>
                    <div class="gb-trk"><i :style="{ width: `${bar.width.toFixed(1)}%` }" /></div>
                    <b>{{ figureText(bar.value) }}</b>
                </div>
            </div>
        </div>
    </Panel>
</template>
