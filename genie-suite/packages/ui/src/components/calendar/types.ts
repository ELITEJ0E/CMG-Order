/** The calendar's words, each already translated by the app. */
export interface CalendarText {
    previousMonth: string;
    nextMonth: string;
    /** The month and year lists' names, when the header has them. */
    month: string;
    year: string;
    /** January to December, and Sunday to Saturday as the days' column heads ("Su"). */
    months: readonly string[];
    days: readonly string[];
}

export const CALENDAR_TEXT: CalendarText = {
    previousMonth: 'Previous month',
    nextMonth: 'Next month',
    month: 'Month',
    year: 'Year',
    months: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    days: ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'],
};
