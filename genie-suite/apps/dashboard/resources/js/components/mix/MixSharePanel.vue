<script setup lang="ts">
import type { SheetSection } from '@genie/ui/lib/page-export';
import { useExportSection } from '@genie/ui/lib/page-export';
import { changeCell, numberCell, textCell } from '@genie/ui/lib/page-export';
import { IconChevronDown } from '@tabler/icons-vue';
import { computed, useTemplateRef } from 'vue';
import MixShareCard from '@/components/mix/MixShareCard.vue';
import { Panel } from '@/components/panel';
import { useComparison } from '@/composables/useComparison';
import { pluralNoun, useEmptyLine } from '@/composables/useEmptyLine';
import { useTileFit } from '@/composables/useTileFit';
import { __ } from '@/i18n';
import { formatPercent } from '@/lib/format';
import { daypartHours } from '@/lib/hours';
import { changeCell as changeOf } from '@/lib/metrics';
import { MIX_PAGES } from '@/lib/mix';
import type { MixLens } from '@/lib/mix';
import { pointName } from '@/lib/trend-chart';
import type { MixSegmentRowData } from '@/types/generated/Sales';

/**
 * A mix page's second card (hi-fi v1.2 "Channel Share Over Time"): a small
 * card per segment, in the first card's order, every segment in one row on a
 * wide page and fewer to a row as the panel narrows (`.share-cards`). Its page
 * leaves it out when there are none; as a card on My Dashboard it says so.
 *
 * In a tile of a set height, the small cards that fit show, then Show All,
 * which grows the tile to every card (`useTileFit`).
 */
const props = defineProps<{
    lens: MixLens;
    segments: MixSegmentRowData[];
}>();

const title = computed(() =>
    __(':segment Share Over Time', {
        segment: __(MIX_PAGES[props.lens].segment),
    }),
);

const emptyLine = useEmptyLine();
const { legend } = useComparison();

function segmentName(segment: MixSegmentRowData): string {
    return props.lens === 'daypart' ? __(segment.name) : segment.name;
}

function share(value: number | null | undefined) {
    return numberCell(value, formatPercent(value));
}

/**
 * The card in the Excel export: each segment's share against the
 * comparison's with its move, as its small card prints them, then the
 * points its line draws, a column a segment.
 */
useExportSection(() => {
    if (props.segments.length === 0) {
        return null;
    }

    const compared = props.segments.some(
        (row) => row.previousSharePct !== null,
    );
    const shares: SheetSection = {
        columns: [
            __(MIX_PAGES[props.lens].segment),
            __('Share'),
            ...(compared ? [legend.value, __('Change')] : []),
        ],
        rows: props.segments.map((row) => [
            textCell(segmentName(row)),
            share(row.sharePct),
            ...(compared
                ? [
                      share(row.previousSharePct),
                      changeCell(
                          changeOf(
                              'percent',
                              row.sharePct,
                              row.previousSharePct,
                          ),
                      ),
                  ]
                : []),
        ]),
    };
    // The points the lines are cut on, by their first day.
    const points = [
        ...new Map(
            props.segments
                .flatMap((row) => row.sharePoints)
                .map((point) => [point.start, point]),
        ).values(),
    ].sort((a, b) => a.start.localeCompare(b.start));

    if (points.length === 0) {
        return shares;
    }

    return [
        shares,
        {
            title: __('Points'),
            columns: [__('Point'), ...props.segments.map(segmentName)],
            rows: points.map((point) => [
                textCell(pointName({ ...point, hour: null })),
                ...props.segments.map((row) => {
                    const at = row.sharePoints.find(
                        (p) => p.start === point.start,
                    );

                    return at ? share(at.sharePct) : textCell(null);
                }),
            ]),
        },
    ];
});

const grid = useTemplateRef<HTMLElement>('grid');
const { open, collapsible, isMore, toggleOpen } = useTileFit({
    list: grid,
    button: useTemplateRef<HTMLElement>('showAll'),
    items: '.share-card',
    count: () => props.segments.length,
});

const showAllLabel = computed(() =>
    __('Show All :count :things', {
        count: String(props.segments.length),
        things: __(MIX_PAGES[props.lens].title),
    }),
);
</script>

<template>
    <Panel :title="title" panel-class="share-panel">
        <p v-if="segments.length === 0" class="data-tbl-empty" role="status">
            {{ emptyLine(pluralNoun(__(MIX_PAGES[lens].segment))) }}
        </p>
        <template v-else>
            <div
                ref="grid"
                class="share-cards"
                :data-n="Math.min(segments.length, 6)"
                :data-shown-all="open && collapsible ? '' : undefined"
            >
                <MixShareCard
                    v-for="(segment, index) in segments"
                    :key="segment.key"
                    :data-fit-more="isMore(index) ? '' : undefined"
                    :name="lens === 'daypart' ? __(segment.name) : segment.name"
                    :hours="
                        lens === 'daypart'
                            ? daypartHours(segment.name)
                            : undefined
                    "
                    :share-pct="segment.sharePct"
                    :previous-share-pct="segment.previousSharePct"
                    :points="segment.sharePoints"
                />
            </div>
            <button
                v-if="collapsible"
                ref="showAll"
                type="button"
                class="data-tbl-showall"
                :aria-expanded="open"
                @click="toggleOpen"
            >
                {{ open ? __('Show Fewer') : showAllLabel }}
                <IconChevronDown aria-hidden="true" />
            </button>
        </template>
    </Panel>
</template>
