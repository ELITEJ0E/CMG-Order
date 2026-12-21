<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { computed, ref } from 'vue';
import { stageCadence, stageColor, stageRule, VISITED_STAGES } from '@/analytics';
import { changeOf } from '@/change';
import RecencyBandDrawer from '@/components/analytics/RecencyBandDrawer.vue';
import { changeCellOf, figureCell, textCell } from '@/exportCells';
import { __, formatNumber, formatShare } from '@/i18n';
import { stageLabel } from '@/segments';
import type { AnalyticsPeriod, LifecycleStageRow, RecencyBandStage } from '@/types/cdp';

/**
 * Member Trends' Recency Distribution (CDP hi-fi `lifecycle.html`): the visited stages' shares in one bar, then each
 * stage with its cadence, Members, share of the four and change against the day before the period. Members who never
 * visited have no recency and are left out (HITL 15). A row opens its band's drawer on the page's dates (v1.1 gaps
 * W20): the row rises above the card's link, and its name is the button. In the page's Excel export: the table.
 */
const props = defineProps<{
    stages: LifecycleStageRow[];
    /** The page's dates, the drawer's. */
    period: AnalyticsPeriod;
    /** The programme's tier names by code, for the drawer. */
    tierNames: Record<string, string>;
}>();

const chosen = ref<RecencyBandStage | null>(null);
const drawerOpen = ref(false);

function openBand(stage: RecencyBandStage): void {
    chosen.value = stage;
    drawerOpen.value = true;
}

/** A click anywhere on the row opens it, as its name does; not a click on the name itself, or one selecting text. */
function openRow(stage: RecencyBandStage, event: MouseEvent): void {
    if ((event.target as HTMLElement).closest('a, button') || window.getSelection()?.toString()) {
        return;
    }

    openBand(stage);
}

const bands = computed(() => {
    const rows = VISITED_STAGES.flatMap((key) => props.stages.filter((row) => row.key === key));
    const total = rows.reduce((sum, row) => sum + row.members, 0);
    const top = Math.max(0, ...rows.map((row) => row.members));

    return rows.map((row) => ({
        key: row.key as RecencyBandStage,
        members: row.members,
        share: total === 0 ? 0 : row.members / total,
        bar: top === 0 ? 0 : row.members / top,
        change: changeOf(row.members, row.previous, { better: row.key === 'active' ? 'higher' : 'lower' }),
    }));
});

const compared = computed(() => props.stages.some((row) => row.previous !== null));

useExportSection(() => ({
    columns: [__('Band'), __('Cadence'), __('Members'), __('Share'), ...(compared.value ? [__('Change')] : [])],
    rows: bands.value.map((band) => [
        textCell(stageLabel(band.key)),
        textCell(stageCadence(band.key)),
        figureCell(formatNumber(band.members)),
        figureCell(formatShare(band.share)),
        ...(compared.value ? [changeCellOf(band.change)] : []),
    ]),
}));

function arrow(change: NonNullable<(typeof bands.value)[number]['change']>): string {
    if (change.direction === 'steady') {
        return '';
    }

    if (change.status === 'flat') {
        return change.direction === 'up' ? '+' : '−';
    }

    return change.direction === 'up' ? '▲ ' : '▼ ';
}
</script>

<template>
    <div class="@container" data-test="recency-bands">
        <div class="share-strip" role="img" :aria-label="bands.map((band) => `${stageLabel(band.key)} ${formatShare(band.share)}`).join(', ')">
            <template v-for="band in bands" :key="band.key">
                <span
                    v-if="band.members > 0"
                    :style="{ width: `${band.share * 100}%`, background: stageColor(band.key) }"
                    :title="__(':stage: :members Members (:share)', { stage: stageLabel(band.key), members: formatNumber(band.members), share: formatShare(band.share) })"
                />
            </template>
        </div>

        <div class="data-tbl-wrap">
            <table class="data-tbl">
                <thead>
                    <tr>
                        <th>{{ __('Band') }}</th>
                        <th class="cadence-col">{{ __('Cadence') }}</th>
                        <th class="r">{{ __('Members') }}</th>
                        <th class="r">{{ __('Share') }}</th>
                        <th v-if="compared" class="r">{{ __('Change') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="band in bands" :key="band.key" class="data-tbl-opens" :data-test="`band-${band.key}`" @click="openRow(band.key, $event)">
                        <td>
                            <span class="data-tbl-bln">
                                <span class="data-tbl-bar" :style="{ width: `${band.bar * 100}%` }" aria-hidden="true" />
                                <span class="data-tbl-nm inline-flex items-center gap-2">
                                    <i class="size-2 shrink-0 rounded-full" :style="{ background: stageColor(band.key) }" aria-hidden="true" />
                                    <button
                                        type="button"
                                        class="data-tbl-act"
                                        aria-haspopup="dialog"
                                        :aria-label="__('Open :band Members', { band: stageLabel(band.key) })"
                                        :data-test="`open-band-${band.key}`"
                                        @click="openBand(band.key)"
                                    >
                                        {{ stageLabel(band.key) }}
                                    </button>
                                </span>
                            </span>
                        </td>
                        <td class="cadence-col">
                            <span class="cadence-pill" :title="stageRule(band.key)">{{ stageCadence(band.key) }}</span>
                        </td>
                        <td class="r" data-test="members">{{ formatNumber(band.members) }}</td>
                        <td class="r">{{ formatShare(band.share) }}</td>
                        <td v-if="compared" class="r">
                            <span v-if="band.change" class="quiet-change" :class="`quiet-change--${band.change.status}`" data-test="change">
                                {{ arrow(band.change) }}{{ band.change.text }}
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <RecencyBandDrawer v-model:open="drawerOpen" :stage="chosen" :period="period" :tier-names="tierNames" />
    </div>
</template>
