<script setup lang="ts">
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@genie/ui/components/popover';
import { useExportSection } from '@genie/ui/lib/page-export';
import { numberCell, textCell } from '@genie/ui/lib/page-export';
import { Link } from '@inertiajs/vue3';
import { IconCheck, IconChevronDown } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import FigureTable from '@/components/page/FigureTable.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { Panel, PanelEmpty } from '@/components/panel';
import {
    PREVIEW_VISIT,
    useDetailPreview,
} from '@/composables/useDetailPreview';
import { useRememberedState } from '@/composables/useRememberedState';
import { __ } from '@/i18n';
import { formatNumber, formatPercent, formatRinggit } from '@/lib/format';
import { QUADRANTS, quadrantName, splitScale } from '@/lib/menu-engineering';
import { changePctCell } from '@/lib/metrics';
import type {
    MenuEngineeringData,
    MenuEngineeringItemData,
    MenuQuadrant,
} from '@/types/generated/Menu';

/**
 * Menu Engineering (hi-fi v0.1 `margin`): every item sold, by its share of
 * units across and its gross profit per unit up, split where the menu (or
 * the picked category) is popular and profitable: Stars, Plowhorses,
 * Puzzles and Dogs. Each axis is centred on its line, each side scaled
 * arithmetically on its own, with no ticks (HITL 30). Hovering or focusing
 * a dot shows the prototype's bubble: the item's name, its units, share
 * and profit per unit. Under the plot, one quadrant's items, most profit
 * per unit first. Dots and rows open the item's slide-in.
 *
 * As a My Dashboard card, the plot alone, with no link to Margin: Margin's
 * own panel opens no page either (call 11 A).
 */
const props = defineProps<{
    engineering: MenuEngineeringData;
    /** The plot without the quadrants' items under it (the card). */
    plotOnly?: boolean;
}>();

const view = useRememberedState<{
    category: string | null;
    quadrant: MenuQuadrant;
}>({ category: null, quadrant: 'star' }, 'menu-engineering');

const categories = computed(() =>
    Object.keys(props.engineering.categories).sort((a, b) =>
        a.localeCompare(b),
    ),
);
const category = computed(() =>
    view.category !== null && categories.value.includes(view.category)
        ? view.category
        : null,
);
const threshold = computed(() =>
    category.value === null
        ? props.engineering.menu
        : props.engineering.categories[category.value],
);

const placed = computed(() =>
    props.engineering.items
        .filter(
            (item) =>
                category.value === null || item.category === category.value,
        )
        .map((item) => ({
            item,
            place: category.value === null ? item.menu : item.inCategory,
        })),
);

const open = ref(false);

function choose(next: string | null) {
    view.category = next;
    open.value = false;
}

const { previewHref } = useDetailPreview();

const dots = computed(() => {
    const line = threshold.value;

    if (line === null) {
        return [];
    }

    const shares = placed.value.map(({ place }) => place.unitSharePct);
    const profits = placed.value.map(({ item }) => item.profitPerUnit);
    const [shareLow, shareHigh] = [Math.min(...shares), Math.max(...shares)];
    const [profitLow, profitHigh] = [
        Math.min(...profits),
        Math.max(...profits),
    ];

    return placed.value.map(({ item, place }) => ({
        item,
        quadrant: place.quadrant,
        left: splitScale(
            place.unitSharePct,
            line.unitSharePct,
            shareLow,
            shareHigh,
        ),
        bottom: splitScale(
            item.profitPerUnit,
            line.profitPerUnit,
            profitLow,
            profitHigh,
        ),
        tip: __(':units units, :share of units, :profit profit per unit', {
            units: formatNumber(item.units),
            share: formatPercent(place.unitSharePct, 2),
            profit: formatRinggit(item.profitPerUnit),
        }),
    }));
});

/**
 * The plot in the Excel export: the lines it is split at, then a row a dot,
 * as its bubble reads, with the group it falls in.
 */
useExportSection(() => {
    const line = threshold.value;

    if (line === null || placed.value.length === 0) {
        return null;
    }

    const share = (pct: number) => numberCell(pct, formatPercent(pct, 2));
    const ringgit = (value: number) => numberCell(value, formatRinggit(value));

    return [
        {
            title: category.value ?? __('All Categories'),
            columns: ['', __('Units Share'), __('Profit per Unit')],
            rows: [
                [
                    { value: __('Split at'), bold: true },
                    share(line.unitSharePct),
                    ringgit(line.profitPerUnit),
                ],
            ],
        },
        {
            columns: [
                __('Item'),
                __('Group'),
                __('Units'),
                __('Units Share'),
                __('Profit per Unit'),
            ],
            rows: placed.value.map(({ item, place }) => [
                textCell(item.name),
                textCell(__(quadrantName(place.quadrant))),
                numberCell(item.units, formatNumber(item.units)),
                share(place.unitSharePct),
                ringgit(item.profitPerUnit),
            ]),
        },
    ];
});

/** The dot under the pointer or keyboard focus, whose bubble shows. */
const tipKey = ref<string | null>(null);
const tipDot = computed(
    () => dots.value.find((dot) => dot.item.key === tipKey.value) ?? null,
);

/** The bubble keeps inside the plot near its sides. */
function tipEdge(left: number): string | null {
    return left < 0.15 ? 'is-start' : left > 0.85 ? 'is-end' : null;
}

const counts = computed(
    () =>
        Object.fromEntries(
            QUADRANTS.map(({ id }) => [
                id,
                placed.value.filter(({ place }) => place.quadrant === id)
                    .length,
            ]),
        ) as Record<MenuQuadrant, number>,
);

type Row = MenuEngineeringItemData & { unitSharePct: number };

const rows = computed<Row[]>(() =>
    placed.value
        .filter(({ place }) => place.quadrant === view.quadrant)
        .map(({ item, place }) => ({
            ...item,
            unitSharePct: place.unitSharePct,
        })),
);

const columns: FigureColumn<Row>[] = [
    {
        key: 'category',
        label: __('Category'),
        align: 'start',
        text: (row) => row.category,
    },
    {
        key: 'subcategory',
        label: __('Sub-category'),
        align: 'start',
        text: (row) => row.subcategory,
    },
    {
        key: 'share',
        label: __('Units Share'),
        text: (row) => formatPercent(row.unitSharePct, 2),
        value: (row) => row.unitSharePct,
    },
    {
        key: 'perUnit',
        label: __('Profit per Unit'),
        text: (row) => formatRinggit(row.profitPerUnit),
        value: (row) => row.profitPerUnit,
    },
    {
        key: 'grossProfit',
        label: __('Gross Profit'),
        text: (row) => formatRinggit(row.grossProfit),
        value: (row) => row.grossProfit,
    },
    {
        key: 'change',
        label: __('Change'),
        change: (row) => changePctCell(row.grossProfitChangePct),
        value: (row) => row.grossProfitChangePct,
    },
];
</script>

<template>
    <Panel
        :title="__('Menu Engineering')"
        :tooltip="
            __(
                'Popular: a share of units of at least 70% of an equal share. Profitable: gross profit per unit at least the average. Stars are both, Plowhorses popular only, Puzzles profitable only, Dogs neither.',
            )
        "
    >
        <template v-if="categories.length > 1" #actions>
            <Popover v-model:open="open">
                <PopoverTrigger as-child>
                    <button
                        type="button"
                        class="rank-by"
                        :aria-label="
                            __('Category: :category', {
                                category: category ?? __('All Categories'),
                            })
                        "
                    >
                        <span class="rank-by-k">{{ __('Category') }}</span>
                        <b>{{ category ?? __('All Categories') }}</b>
                        <IconChevronDown aria-hidden="true" />
                    </button>
                </PopoverTrigger>
                <PopoverContent
                    align="end"
                    :side-offset="6"
                    class="filter-pop rank-by-pop menu-eng-pop"
                    :aria-label="__('Category')"
                >
                    <button
                        v-for="option in [null, ...categories]"
                        :key="option ?? ''"
                        type="button"
                        class="filter-opt"
                        :class="{ 'is-sel': option === category }"
                        :aria-pressed="option === category"
                        @click="choose(option)"
                    >
                        {{ option ?? __('All Categories') }}
                        <IconCheck class="filter-opt-tick" aria-hidden="true" />
                    </button>
                </PopoverContent>
            </Popover>
        </template>

        <PanelEmpty
            v-if="dots.length === 0"
            variant="inline"
            :message="__('No items sold in this period.')"
        />
        <template v-else>
            <div class="menu-eng">
                <span class="menu-eng-y" aria-hidden="true">
                    {{ __('Profit per Unit') }} →
                </span>
                <div
                    class="menu-eng-plot"
                    role="group"
                    :aria-label="
                        __(':count items by units share and profit per unit', {
                            count: String(dots.length),
                        })
                    "
                >
                    <i class="menu-eng-mid is-x" aria-hidden="true" />
                    <i class="menu-eng-mid is-y" aria-hidden="true" />
                    <span class="menu-eng-q is-tl" aria-hidden="true">{{
                        __('Puzzles')
                    }}</span>
                    <span class="menu-eng-q is-tr" aria-hidden="true">{{
                        __('Stars')
                    }}</span>
                    <span class="menu-eng-q is-bl" aria-hidden="true">{{
                        __('Dogs')
                    }}</span>
                    <span class="menu-eng-q is-br" aria-hidden="true">{{
                        __('Plowhorses')
                    }}</span>
                    <Link
                        v-for="dot in dots"
                        :key="dot.item.key"
                        :href="
                            previewHref(
                                { kind: 'item', key: dot.item.key },
                                dot.item.name,
                            )
                        "
                        v-bind="PREVIEW_VISIT"
                        class="menu-eng-dot"
                        :class="`is-${dot.quadrant}`"
                        :style="{
                            left: `${(dot.left * 100).toFixed(2)}%`,
                            bottom: `${(dot.bottom * 100).toFixed(2)}%`,
                        }"
                        :aria-label="`${dot.item.name}: ${dot.tip}`"
                        @pointerenter="tipKey = dot.item.key"
                        @pointerleave="tipKey = null"
                        @focus="tipKey = dot.item.key"
                        @blur="tipKey = null"
                    />
                    <div
                        v-if="tipDot"
                        class="menu-eng-tip"
                        :class="tipEdge(tipDot.left)"
                        :style="{
                            left: `${(tipDot.left * 100).toFixed(2)}%`,
                            bottom: `${(tipDot.bottom * 100).toFixed(2)}%`,
                        }"
                        aria-hidden="true"
                    >
                        <b>{{ tipDot.item.name }}</b>
                        <span>{{ tipDot.tip }}</span>
                    </div>
                </div>
                <span class="menu-eng-x" aria-hidden="true">
                    {{ __('Units Share') }} →
                </span>
            </div>

            <template v-if="!plotOnly">
                <SegmentedSwitch
                    v-model="view.quadrant"
                    class="menu-eng-switch"
                    :aria-label="__('Quadrant')"
                    :options="
                        QUADRANTS.map(({ id, label }) => ({
                            value: id,
                            label: `${__(label)} (${counts[id]})`,
                        }))
                    "
                />
                <FigureTable
                    :key="`${view.quadrant}:${category ?? ''}`"
                    :rows="rows"
                    :row-key="(row) => row.key"
                    :name-label="__('Item')"
                    :name="(row) => row.name"
                    :href="
                        (row) =>
                            previewHref(
                                { kind: 'item', key: row.key },
                                row.name,
                            )
                    "
                    opens-preview
                    :columns="columns"
                    :ranked-by="{ key: 'perUnit', direction: 'desc' }"
                    :row-noun="__('Items')"
                    :empty-message="__('No items in this quadrant.')"
                />
            </template>
        </template>
    </Panel>
</template>
