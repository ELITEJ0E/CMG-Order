<script setup lang="ts">
import { computed } from 'vue';
import HourlyColumns from '@/components/measure/HourlyColumns.vue';
import MeasureHead from '@/components/measure/MeasureHead.vue';
import WeekdayHourHeat from '@/components/measure/WeekdayHourHeat.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { PanelEmpty } from '@/components/panel';
import { Panel } from '@/components/panel';
import { useRememberedState } from '@/composables/useRememberedState';
import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import { formatMeasureFigure } from '@/lib/measure-page';
import { changeCell, metricDefinition } from '@/lib/metrics';
import type { HourFigureData } from '@/types/generated/Operations';
import type { MetricData } from '@/types/generated/Shared';

type View = 'hour' | 'weekday';

/**
 * A time measure's first card (hi-fi v0.1 "Average Order Prep Time Trend"):
 * the period's figure with its change, then the time through the day, by
 * hour or by weekday and hour.
 */
const props = defineProps<{
    id: MetricId;
    metric: MetricData;
    hours: { byHour: HourFigureData[]; byWeekdayHour: HourFigureData[] };
}>();

const definition = computed(() => metricDefinition(props.id));

const view = useRememberedState<{ by: View }>(
    { by: 'hour' },
    `measure-hours:${props.id}`,
);

const change = computed(() =>
    changeCell(
        definition.value.format,
        props.metric.value,
        props.metric.previous,
        definition.value.better,
    ),
);

const format = (seconds: number) => formatMeasureFigure(props.id, seconds);
</script>

<template>
    <Panel :title="__(':measure Trend', { measure: __(definition.label) })">
        <template #actions>
            <SegmentedSwitch
                v-model="view.by"
                :aria-label="__('Show the time')"
                :options="[
                    { value: 'hour', label: __('By Hour') },
                    { value: 'weekday', label: __('Weekday and Hour') },
                ]"
            />
        </template>
        <div class="measure-trend">
            <MeasureHead
                :label="__(definition.label)"
                :value="metric.value"
                :figure="formatMeasureFigure(id, metric.value)"
                :change="change"
            />
            <PanelEmpty
                v-if="hours.byHour.length === 0 || metric.value === null"
                variant="inline"
                :message="__('No data for this period.')"
            />
            <HourlyColumns
                v-else-if="view.by === 'hour'"
                :label="__(definition.label)"
                :hours="hours.byHour"
                :average="metric.value"
                :format="format"
            />
            <WeekdayHourHeat
                v-else
                :label="__(definition.label)"
                :cells="hours.byWeekdayHour"
                :format="format"
            />
        </div>
    </Panel>
</template>
