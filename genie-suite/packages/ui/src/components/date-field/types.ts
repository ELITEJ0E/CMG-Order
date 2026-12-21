import type { CalendarText } from '../calendar/types';

/** The date field's words, each already translated by the app. */
export interface DateFieldText {
    /** "DD/MM/YYYY". */
    placeholder: string;
    /** The calendar button's name and the calendar's: "Choose a date". */
    choose: string;
    calendar: CalendarText;
}
