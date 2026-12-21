<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { figureCell, textCell } from '@/exportCells';
import { __, formatNumber, formatShare, formatYearMonth } from '@/i18n';
import type { JoinCohort } from '@/types/cdp';

/**
 * Member Trends' Cohort Retention Analysis (CDP hi-fi `lifecycle.html`, 17 Nov): each month's joiners and the share
 * of them who visited in each of Month 1 to 11 after, on the heat ramp's first four steps in fixed 10-point bins (30%
 * reads the same in any month). No Month 0: everyone joined in it. An Average row over the cohorts, weighted by their
 * size, leaving out the month not finished yet, which shows grey with a star; the newest cohort, whose Month 1 has not
 * finished, an empty cell saying so. Hovering a cell (v1.1 `lifecycle.html` `showCtip`, `wireDiagonals`) shows the
 * dark tooltip and outlines every cell of the same calendar month, the diagonal. In the page's Excel export: the table,
 * each share a percentage, the month not finished starred.
 */
const props = defineProps<{
    cohorts: JoinCohort[];
    asOf: string;
}>();

const MONTHS = Array.from({ length: 11 }, (_, index) => index + 1);

/** The calendar month `after` months on from `month` (`2026-10`). */
function monthAfter(month: string, after: number): string {
    const [year, number] = month.split('-').map(Number);

    return new Date(Date.UTC(year, number - 1 + after, 1)).toISOString().slice(0, 7);
}

/** The as-of month, unless the as-of date is its last day. */
const unfinished = computed(() => {
    const next = new Date(`${props.asOf}T00:00:00Z`);
    next.setUTCDate(next.getUTCDate() + 1);

    return next.toISOString().slice(0, 7) === props.asOf.slice(0, 7) ? props.asOf.slice(0, 7) : null;
});

function bin(share: number): number {
    return share < 0.2 ? 1 : share < 0.3 ? 2 : share < 0.4 ? 3 : 4;
}

const rows = computed(() =>
    props.cohorts.map((cohort) => ({
        month: cohort.month,
        members: cohort.members,
        cells: MONTHS.map((after) => {
            const cell = cohort.months[after];

            return cell ? { ...cell, after, partial: monthAfter(cohort.month, after) === unfinished.value } : null;
        }),
        // The newest cohort: its Month 1 has not finished (v1.1 `isAccruingRow`).
        accruing: !cohort.months[1],
    })),
);

/** The calendar month a cell reads: cells of one month form a diagonal. */
const hovered = ref<string | null>(null);
const tipEl = ref<HTMLElement | null>(null);
const tip = ref<{ head: string; month: string; strong: string; text: string; x: number; y: number; shown: boolean } | null>(null);

/**
 * The dark tooltip over the cell (v1.1 `showCtip`): centred on it, above it unless that would run under the top bar,
 * kept inside the window. An Average cell's sits over the table's head.
 */
async function showTip(event: MouseEvent, content: { head: string; month: string; strong?: string; text: string }, calendar: string | null = null): Promise<void> {
    const cell = event.currentTarget as HTMLElement;
    hovered.value = calendar;
    tip.value = { strong: '', ...content, x: 0, y: 0, shown: false };
    await nextTick();

    if (!tipEl.value || !tip.value) {
        return;
    }

    const rect = cell.getBoundingClientRect();
    const head = calendar === null ? cell.closest('table')?.tHead?.getBoundingClientRect() : null;
    const top = head?.top ?? rect.top;
    const { offsetWidth: width, offsetHeight: height } = tipEl.value;
    const GAP = 8;
    const below = top - height - GAP < 72;
    tip.value.x = Math.max(12, Math.min(window.innerWidth - width - 12, rect.left + rect.width / 2 - width / 2));
    tip.value.y = below ? Math.min(window.innerHeight - height - 12, rect.bottom + GAP) : Math.max(12, top - height - GAP);
    tip.value.shown = true;
}

function hideTip(): void {
    hovered.value = null;
    tip.value = null;
}

onMounted(() => window.addEventListener('scroll', hideTip, true));
onBeforeUnmount(() => window.removeEventListener('scroll', hideTip, true));

/** "Month 3 (Aug 2026)". */
function monthLabel(cohort: string, after: number): string {
    return __('Month :after (:month)', { after, month: formatYearMonth(monthAfter(cohort, after)) });
}

const average = computed(() =>
    MONTHS.map((_, index) => {
        const full = rows.value.flatMap((row) => {
            const cell = row.cells[index];

            return cell && !cell.partial ? [{ visited: cell.visited, members: row.members }] : [];
        });
        const members = full.reduce((sum, cell) => sum + cell.members, 0);

        return members === 0 ? null : full.reduce((sum, cell) => sum + cell.visited, 0) / members;
    }),
);

useExportSection(() =>
    rows.value.length === 0
        ? null
        : {
              columns: [__('Cohort'), __('Size'), ...MONTHS.map((after) => __('Month :month', { month: after }))],
              rows: [
                  [textCell(__('Average')), textCell(null), ...average.value.map((share) => figureCell(share === null ? null : `${Math.round(share * 100)}%`))],
                  ...rows.value.map((row) => [
                      textCell(formatYearMonth(row.month)),
                      figureCell(formatNumber(row.members)),
                      ...row.cells.map((cell) => figureCell(cell ? `${Math.round(cell.share * 100)}%${cell.partial ? '*' : ''}` : null)),
                  ]),
              ],
          },
);

function cellTip(event: MouseEvent, month: string, members: number, cell: { visited: number; share: number; after: number; partial: boolean }): void {
    void showTip(
        event,
        {
            head: formatYearMonth(month),
            month: monthLabel(month, cell.after),
            strong: formatShare(cell.share),
            text: __(' (:visited of :members):unfinished', {
                visited: formatNumber(cell.visited),
                members: formatNumber(members),
                unfinished: cell.partial ? __(', month not finished') : '',
            }),
        },
        monthAfter(month, cell.after),
    );
}
</script>

<template>
    <p v-if="rows.length === 0" class="data-tbl-empty">{{ __('No Member has joined yet.') }}</p>
    <div v-else class="@container">
        <div class="overflow-x-auto">
            <table class="cohort-tbl" data-test="cohorts">
                <thead>
                    <tr>
                        <th>{{ __('Cohort') }}</th>
                        <th class="cohort-size">{{ __('Size') }}</th>
                        <th v-for="after in MONTHS" :key="after">{{ __('Month :month', { month: after }) }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="cohort-avg" data-test="cohort-average">
                        <td>{{ __('Average') }}</td>
                        <td class="cohort-size" />
                        <template v-for="(share, index) in average" :key="index">
                            <td
                                v-if="share !== null"
                                class="cohort-cell"
                                @mouseenter="
                                    showTip($event, {
                                        head: __('Weighted Average'),
                                        month: __('Month :month', { month: index + 1 }),
                                        strong: formatShare(share),
                                        text: __(' weighted average across cohorts'),
                                    })
                                "
                                @mouseleave="hideTip"
                            >
                                {{ Math.round(share * 100) + '%' }}
                            </td>
                            <td v-else />
                        </template>
                    </tr>
                    <tr v-for="row in rows" :key="row.month" :data-test="`cohort-${row.month}`">
                        <td>{{ formatYearMonth(row.month) }}</td>
                        <td class="cohort-size">{{ formatNumber(row.members) }}</td>
                        <td
                            v-if="row.accruing"
                            class="cohort-cell"
                            :class="{ 'is-diag': hovered === monthAfter(row.month, 1) }"
                            data-test="cohort-accruing"
                            @mouseenter="showTip($event, { head: formatYearMonth(row.month), month: monthLabel(row.month, 1), text: __('Month not finished') }, monthAfter(row.month, 1))"
                            @mouseleave="hideTip"
                        />
                        <template v-for="(cell, index) in row.cells" :key="index">
                            <td
                                v-if="cell"
                                class="cohort-cell"
                                :class="[cell.partial ? 'cohort-cell--part' : `cohort-cell--${bin(cell.share)}`, { 'is-diag': hovered === monthAfter(row.month, cell.after) }]"
                                @mouseenter="cellTip($event, row.month, row.members, cell)"
                                @mouseleave="hideTip"
                            >
                                {{ Math.round(cell.share * 100) }}<sup v-if="cell.partial" class="cohort-star">*</sup>
                            </td>
                            <td v-else-if="!(row.accruing && index === 0)" />
                        </template>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="heat-key heat-key--steps mt-3">
            <span>{{ __('Under 20%') }}</span>
            <i aria-hidden="true" />
            <span>{{ __('40%+') }}</span>
            <span class="heat-key-note">{{ __('* Month not finished') }}</span>
        </div>
        <Teleport to="body">
            <div
                v-if="tip"
                ref="tipEl"
                class="cohort-tip"
                :class="{ 'is-shown': tip.shown }"
                role="tooltip"
                data-test="cohort-tip"
                :style="{ left: `${tip.x}px`, top: `${tip.y}px` }"
            >
                <div class="cohort-tip-h">
                    {{ tip.head }}<span class="cohort-tip-m">{{ tip.month }}</span>
                </div>
                <div class="cohort-tip-b">
                    <b v-if="tip.strong">{{ tip.strong }}</b>{{ tip.text }}
                </div>
            </div>
        </Teleport>
    </div>
</template>
