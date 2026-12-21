import { agoText as sharedAgoText } from '@genie/ui/lib/date-text';
import { __ } from '@/i18n';

/**
 * How dates are written (Period and Comparison Guidelines §3): the suite's
 * (`@genie/ui/lib/date-text`), with `agoText` in the Dashboard's words.
 */

export {
    dateText,
    dayMonthText,
    dayText,
    hourText,
    momentText,
    monthRangeText,
    monthText,
    rangeText,
    shortMonthText,
    spanText,
    timeText,
    weekdayName,
    weekdayText,
} from '@genie/ui/lib/date-text';

/**
 * "2 minutes ago" (hi-fi v1.2's data status), in the reader's language: the suite's
 * `agoText` with the Dashboard's translations.
 */
export function agoText(at: Date, now: Date): string {
    return sharedAgoText(at, now, __);
}
