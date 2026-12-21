import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import { formatCompactNumber, formatPercent } from '@/lib/format';
import { metricDefinition } from '@/lib/metrics';
import type { MemberNotesData } from '@/types/generated/Members';
import type { RewardNotesData } from '@/types/generated/Rewards';
import type { MetricData } from '@/types/generated/Shared';

/**
 * The line a KPI card shows under its change, worded once for its page and
 * for My Dashboard's card of the same measure (data/card-components.ts).
 */

/** An Operations card's note: the slowest outlet, or the one with the worst rate. */
export function operationsNote(
    id: MetricId,
    metric: MetricData | undefined,
): string | undefined {
    const outlet = metric?.context;

    if (!outlet) {
        return undefined;
    }

    const definition = metricDefinition(id);

    if (definition.format === 'duration') {
        return __('Slowest: :outlet', { outlet });
    }

    return definition.better === 'higher'
        ? __('Lowest: :outlet', { outlet })
        : __('Highest: :outlet', { outlet });
}

/** A Members card's note: Active Members' share of all members. */
export function memberNote(
    id: MetricId,
    notes: MemberNotesData | null,
): string | undefined {
    const share = notes?.activeSharePct ?? null;

    if (id === 'activeMembers' && share !== null) {
        return __(':share of members', { share: formatPercent(share) });
    }

    return undefined;
}

/**
 * A Rewards card's note: Reward Cost is a share of member sales, and Points
 * Outstanding's value is so many points.
 */
export function rewardNote(
    id: MetricId,
    metric: MetricData,
    notes: RewardNotesData | null,
): string | undefined {
    if (id === 'rewardCost' && metric.value !== null) {
        return __('of member sales');
    }

    const points = notes?.pointsOutstanding ?? null;

    if (id === 'pointsOutstanding' && points !== null) {
        return __(':points points', { points: formatCompactNumber(points) });
    }

    return undefined;
}
