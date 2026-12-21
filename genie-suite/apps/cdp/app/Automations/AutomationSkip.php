<?php

namespace App\Automations;

/**
 * Why an Automation did not fire for a Moment it was due on (K8a), kept on the firing so it is considered once.
 */
enum AutomationSkip: string
{
    /** Due more than RunAutomation::STALE_DAYS ago, as a Moment written late (D14). */
    case Stale = 'stale';

    /** It already reached the Member this time, or within its days (the trigger's once rule). */
    case Capped = 'capped';

    /** No longer so: the birthday or the points' expiry moved, the Member visited again, or was anonymised. */
    case Changed = 'changed';

    /** Not a Member of its Preferred Outlets. */
    case Outlet = 'outlet';
}
