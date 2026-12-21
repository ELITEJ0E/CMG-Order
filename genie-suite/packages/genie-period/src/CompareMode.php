<?php

namespace Genie\Period;

/** What a period is compared with (Period and Comparison Guidelines §6.2). The client's `CompareMode` (`@genie/ui/lib/period`). */
enum CompareMode: string
{
    /** The default: see Compare::previousPeriod(). */
    case Previous = 'previous';

    /** See Compare::yearBefore(). */
    case Year = 'year';

    /** The dates picked, whatever Match By says. */
    case Custom = 'custom';
}
