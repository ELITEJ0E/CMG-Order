import type { Better } from '@/lib/change-status';

export type StatusPillTone = 'good' | 'watch' | 'bad' | 'neutral';

export interface TargetScorecardRow {
    id: string;
    metric: string;
    actual: number;
    target: number;
    delta: number;
    higherBetter: boolean;
    valueKind: 'currency' | 'currency2' | 'percent' | 'count';
    status: string;
    statusTone: StatusPillTone;
    sparkline?: number[];
}

export interface HourBar {
    label: string;
    value: number | null;
    formatted?: string | null;
    peak?: boolean;
}

export interface DayOfWeekBar {
    label: string;
    value: number;
    formatted: string;
    best?: boolean;
}

/** Wire shape for segmentSpendComparison — formatted at the
 * Vue leaf via domain-panel-rendering.ts's dayOfWeekCurrencyBars() into a
 * DayOfWeekBar before reaching DayOfWeekBarsChart.vue. */
export interface DayOfWeekBarRow {
    label: string;
    value: number;
}

export interface WeekHeatDaypart {
    label: string;
    startCol: number;
    span: number;
    tip?: string;
}

export interface WeekHeatCell {
    dayIndex: number;
    hourIndex: number;
    /** Intensity band 1–5 (prototype `.hc.s1`–`.s5`). */
    intensity: 1 | 2 | 3 | 4 | 5;
    tip?: string;
}

export interface WeekHeatGridData {
    /** Hour axis labels (typically 18 trading hours). */
    hours: string[];
    days: string[];
    dayparts?: WeekHeatDaypart[];
    cells: WeekHeatCell[];
    dayTotals?: string[];
    legendMin?: string;
    legendMax?: string;
    peakLabel?: string;
}

export interface ItemRunBlock {
    id: string;
    label: string;
    entityId?: string;
    dayIndex: number;
    startHourIndex: number;
    span: number;
    color: string;
    tip?: string;
}

export interface ItemRunHeatGridData {
    hours: string[];
    days: string[];
    dayparts?: WeekHeatDaypart[];
    runs: ItemRunBlock[];
    headerNote?: string;
}

export interface StackedAreaPoint {
    label: string;
    values: Record<string, number>;
}

export interface StackedAreaSeries {
    key: string;
    label: string;
    color: string;
    gross?: number;
}

export interface StackedAreaMixData {
    series: StackedAreaSeries[];
    points: StackedAreaPoint[];
}

export interface FunnelStage {
    id: string;
    label: string;
    sublabel?: string;
    value: number;
    formatted: string;
    pctOfFirst: number;
    dropLabel?: string;
    color?: string;
}

export interface MatrixBubble {
    id: string;
    label: string;
    x: number;
    y: number;
    size: number;
    color?: string;
    tip?: string;
}

export interface CohortHeatmapData {
    rowLabels: string[];
    colLabels: string[];
    /** Row-major cells; null = empty (`.cx`). Values 0–1 retention or band 0–5. */
    cells: Array<Array<number | null>>;
    formatCell?: 'pct' | 'band';
}

export interface PnLSummaryRow {
    id: string;
    metric: string;
    actual: string;
}

export interface CustomerMetricTile {
    label: string;
    value: string;
    trendLabel?: string;
    isEmpty?: boolean;
}

export interface DeltaCellValue {
    value: string;
    direction: 'up' | 'down' | 'steady';
    /** Which way is good (lib/change-status.ts); higher when not given. */
    better?: Better;
}
