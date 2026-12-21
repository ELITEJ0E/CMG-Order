/**
 * The Period and Compare filters' model (Period and Comparison Guidelines): days and ranges of days, the Period
 * pill's presets and steps, what each comparison resolves to, and a range as one URL value. Pure; every range ends
 * by `today`, the business date the app's server sends. How dates are written is `@genie/ui/lib/date-text`.
 */

export * from './compare-filter';
export * from './date-range';
export * from './period-filter';
export * from './period-token';
