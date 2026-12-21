<script setup lang="ts">
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@genie/ui/components/popover';
import { useExportSection } from '@genie/ui/lib/page-export';
import { numberCell } from '@genie/ui/lib/page-export';
import { Link } from '@inertiajs/vue3';
import { IconCheck, IconChevronDown } from '@tabler/icons-vue';
import { useStorage } from '@vueuse/core';
import { computed, ref } from 'vue';
import { Panel } from '@/components/panel';
import {
    PREVIEW_VISIT,
    useDetailPreview,
} from '@/composables/useDetailPreview';
import { usePeriodPhrase } from '@/composables/useEmptyLine';
import { __ } from '@/i18n';
import { changeStatus, signedChange } from '@/lib/change-status';
import type { ChangeStatus } from '@/lib/change-status';
import {
    formatCompactCurrency,
    formatPercent,
    formatSignedPercent,
} from '@/lib/format';
import type {
    OutletRankEntryData,
    OutletRankingData,
} from '@/types/generated/Outlets';

/**
 * Outlet Ranking (hi-fi v0.1, My Dashboard): the best and the worst five
 * outlets on the measure picked under Rank By. A change is drawn as a bar
 * either side of a middle line, the bar and figure in its outlet's status
 * (hi-fi v1.2): Same-Store Growth by its percent, Net Sales Change by its
 * printed figure as the prototype reads it ("+RM 1.7k" is 1.7; HITL 31).
 * Gross Margin % is a level, not a change: the outlet's name in a neutral
 * bar sized by its margin, as Movers draws a share, the figure beside it
 * (HITL 31 b). Each row opens the outlet's slide-in.
 */
const props = defineProps<{
    ranking: Record<RankBy, OutletRankingData>;
}>();

export type RankBy = 'sameStoreGrowth' | 'netSalesChange' | 'grossMargin';

const MEASURES: { id: RankBy; label: string; diverging: boolean }[] = [
    { id: 'sameStoreGrowth', label: 'Same-Store Growth', diverging: true },
    { id: 'netSalesChange', label: 'Net Sales Change', diverging: true },
    { id: 'grossMargin', label: 'Gross Margin %', diverging: false },
];

/** The person's last pick, kept in this browser. */
const stored = useStorage<RankBy>('genie_outlet_rank_by', 'sameStoreGrowth');
const rankBy = computed<RankBy>(() =>
    MEASURES.some((measure) => measure.id === stored.value)
        ? stored.value
        : 'sameStoreGrowth',
);
const measure = computed(
    () => MEASURES.find((candidate) => candidate.id === rankBy.value)!,
);
const open = ref(false);

const { previewHref } = useDetailPreview();

const current = computed(() => props.ranking[rankBy.value]);

const groups = computed(() => {
    const { count, top, bottom } = current.value;

    return [
        { label: __('Top :n of :count', { n: top.length, count }), rows: top },
        {
            label: __('Bottom :n of :count', { n: bottom.length, count }),
            rows: bottom,
        },
    ].filter((group) => group.rows.length > 0);
});

/** The largest size on show, so the longest bar fills its half (or the track). */
const largest = computed(() =>
    Math.max(
        0,
        ...[...current.value.top, ...current.value.bottom].map((row) =>
            Math.abs(row.value),
        ),
    ),
);

/** A change's bar, from the middle line: the largest fills its half. */
function fill(row: OutletRankEntryData): Record<string, string> {
    const share = largest.value > 0 ? Math.abs(row.value) / largest.value : 0;
    const width = `${(share * 50).toFixed(1)}%`;

    return row.value >= 0
        ? { left: '50%', width }
        : { left: `${(50 - share * 50).toFixed(1)}%`, width };
}

/** A level's bar behind the name, as `FigureTable`'s `size`: 3% at least, none at zero or below. */
function nameBar(row: OutletRankEntryData): string {
    if (largest.value <= 0 || row.value <= 0) {
        return '0%';
    }

    return `${Math.max(3, (row.value / largest.value) * 100).toFixed(1)}%`;
}

function valueText(row: OutletRankEntryData): string {
    switch (rankBy.value) {
        case 'sameStoreGrowth':
            return formatSignedPercent(row.value);
        case 'netSalesChange':
            return `${row.value < 0 ? '−' : '+'}${formatCompactCurrency(Math.abs(row.value), 1)}`;
        case 'grossMargin':
            return formatPercent(row.value);
    }
}

function status(row: OutletRankEntryData): ChangeStatus | 'level' {
    switch (rankBy.value) {
        case 'sameStoreGrowth':
            return changeStatus(row.value);
        case 'netSalesChange':
            return changeStatus(
                signedChange(valueText(row), row.value < 0 ? 'down' : 'up'),
            );
        case 'grossMargin':
            return 'level';
    }
}

/** The card in the Excel export: its top and bottom by the measure picked. */
useExportSection(() =>
    groups.value.map((group) => ({
        title: group.label,
        columns: [__('Outlet'), __(measure.value.label)],
        rows: group.rows.map((row) => [
            { value: row.name },
            numberCell(row.value, valueText(row)),
        ]),
    })),
);

function choose(next: RankBy) {
    stored.value = next;
    open.value = false;
}

const period = usePeriodPhrase();
</script>

<template>
    <Panel :title="__('Outlet Ranking')" panel-class="rank-card">
        <template #actions>
            <Popover v-model:open="open">
                <PopoverTrigger as-child>
                    <button
                        type="button"
                        class="rank-by"
                        :aria-label="
                            __('Rank By :measure', {
                                measure: __(measure.label),
                            })
                        "
                    >
                        <span class="rank-by-k">{{ __('Rank By') }}</span>
                        <b>{{ __(measure.label) }}</b>
                        <IconChevronDown aria-hidden="true" />
                    </button>
                </PopoverTrigger>
                <PopoverContent
                    align="end"
                    :side-offset="6"
                    class="filter-pop rank-by-pop"
                    :aria-label="__('Rank By')"
                >
                    <button
                        v-for="option in MEASURES"
                        :key="option.id"
                        type="button"
                        class="filter-opt"
                        :class="{ 'is-sel': option.id === rankBy }"
                        :aria-pressed="option.id === rankBy"
                        @click="choose(option.id)"
                    >
                        {{ __(option.label) }}
                        <IconCheck class="filter-opt-tick" aria-hidden="true" />
                    </button>
                </PopoverContent>
            </Popover>
        </template>

        <p v-if="current.count === 0" class="data-tbl-empty" role="status">
            {{
                __('No outlets to rank on this measure :period.', {
                    period,
                })
            }}
        </p>
        <div
            v-else
            class="rank-list"
            :class="{
                'rank-list--rm': rankBy === 'netSalesChange',
                'rank-list--level': !measure.diverging,
            }"
        >
            <template v-for="group in groups" :key="group.label">
                <div class="rank-group">{{ group.label }}</div>
                <Link
                    v-for="row in group.rows"
                    :key="row.id"
                    :href="
                        previewHref({ kind: 'outlet', key: row.id }, row.name)
                    "
                    v-bind="PREVIEW_VISIT"
                    class="rank-row"
                >
                    <span v-if="!measure.diverging" class="data-tbl-bln">
                        <i
                            class="data-tbl-bar"
                            :style="{ width: nameBar(row) }"
                            aria-hidden="true"
                        />
                        <span class="data-tbl-nm rank-name">{{
                            row.name
                        }}</span>
                    </span>
                    <template v-else>
                        <span class="rank-name">{{ row.name }}</span>
                        <span class="rank-track" aria-hidden="true">
                            <i
                                class="rank-fill"
                                :class="`rank-fill--${status(row)}`"
                                :style="fill(row)"
                            />
                        </span>
                    </template>
                    <span
                        class="rank-value"
                        :class="`rank-value--${status(row)}`"
                        >{{ valueText(row) }}</span
                    >
                </Link>
            </template>
        </div>
    </Panel>
</template>
