<?php

namespace App\Customer\Orders;

/**
 * How an All Transactions column filters (slice 12d, D8), and so how its `filter[column]` value reads in the URL.
 */
enum OrderFilterKind: string
{
    /** Text it contains, any case: `HH12`. */
    case Contains = 'contains';

    /** A from–to range of days, either end open: `2026-10-01..2026-10-31`. */
    case Dates = 'dates';

    /** Any of the values ticked, comma separated: `pos,mini_program`. */
    case OneOf = 'oneOf';

    /** `member`, `walk_in` or both, then optionally `:` and part of a Member ID: `member:cus-0001`. */
    case Member = 'member';

    /** A min–max range of whole numbers, either end open: `2..5`. */
    case Count = 'count';

    /** A min–max range in ringgit, either end open, kept in sen: `10..25.50`. */
    case Money = 'money';
}
