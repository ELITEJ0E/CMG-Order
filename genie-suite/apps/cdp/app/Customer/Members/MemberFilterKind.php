<?php

namespace App\Customer\Members;

/**
 * How an All Members column filters (slice 15, D8), and so how its `filter[column]` value reads in the URL.
 */
enum MemberFilterKind: string
{
    /** Text it contains, any case: `nur`. */
    case Contains = 'contains';

    /** Digits of the phone in any format: `012-345 6789` finds `60123456789`. */
    case Phone = 'phone';

    /** Any of the values ticked, comma separated: `active,lapsing`. */
    case OneOf = 'oneOf';

    /** Any of the channels ticked that the Member consents to now, or `none` for no channel. */
    case Consent = 'consent';

    /** In any of the Segments ticked, by ID: `12,15`. */
    case Segments = 'segments';

    /** A from–to range of days, either end open: `2026-10-01..2026-10-31`. */
    case Dates = 'dates';

    /** A min–max range of whole numbers, either end open: `2..5`. */
    case Count = 'count';

    /** A min–max range in ringgit, either end open, kept in sen: `10..25.50`. */
    case Money = 'money';
}
