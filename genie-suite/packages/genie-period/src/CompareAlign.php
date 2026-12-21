<?php

namespace Genie\Period;

/** Match By: how the compared days line up with the period's. The client's `CompareAlign` (`@genie/ui/lib/period`). */
enum CompareAlign: string
{
    /**
     * Day of Week, the default but to date (Compare::defaultAlign()): the same weekday, the same ISO week of the year
     * (D7); week 53 goes 52 weeks back (HITL 40). The period before moves back whole weeks.
     */
    case Weekday = 'weekday';

    /** Exact Date: the same calendar dates, any weekday. */
    case Date = 'date';
}
