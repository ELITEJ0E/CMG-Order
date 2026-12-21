import { formatDecimal } from '@/i18n';

/**
 * The design system's status rule (the Dashboard's `lib/change-status.ts`, hi-fi v1.2 51_status): a change is flat
 * within 1.0 of no change in the unit it is printed in (1.0% for a count, 1.0 pts for a rate), judged on the printed
 * figure; past that it is good when it moves the way the measure is better, else bad. Good draws in --st-up, bad in
 * --st-down, flat in --st-flat, and a flat change shows no arrow.
 */
export type ChangeStatus = 'good' | 'bad' | 'flat';

/** Which way a measure is better: Active Members higher, Lapsing lower. */
export type Better = 'higher' | 'lower';

/** A change smaller than this, in its printed unit, is flat. */
export const CHANGE_THRESHOLD = 1;

export type Change = {
    /** The printed change without its sign: "2.1%", or "0.7 pts" for a rate (the CDP prototype's `changePill`). */
    text: string;
    direction: 'up' | 'down' | 'steady';
    status: ChangeStatus;
};

/** The status of a change given in its printed unit (+2.4 for +2.4% or +2.4 pts). */
export function changeStatus(change: number, better: Better = 'higher'): ChangeStatus {
    const shown = Math.round(change * 10) / 10;

    if (Math.abs(shown) < CHANGE_THRESHOLD) {
        return 'flat';
    }

    return shown > 0 === (better === 'higher') ? 'good' : 'bad';
}

/**
 * A figure's change against the comparison: in percent for a count, in points for a rate (both given as 0 to 1).
 * Null when there is nothing to compare with, or the comparison was 0 for a count.
 */
export function changeOf(now: number | null, was: number | null, options: { better?: Better; rate?: boolean } = {}): Change | null {
    if (now === null || was === null) {
        return null;
    }

    if (!options.rate && was === 0) {
        return null;
    }

    const change = options.rate ? (now - was) * 100 : ((now - was) / Math.abs(was)) * 100;
    const rounded = Math.round(change * 10) / 10;
    const size = formatDecimal(Math.abs(rounded));

    return {
        text: options.rate ? `${size} pts` : `${size}%`,
        direction: rounded > 0 ? 'up' : rounded < 0 ? 'down' : 'steady',
        status: changeStatus(change, options.better),
    };
}
